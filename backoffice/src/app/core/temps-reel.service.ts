import { Injectable, inject, signal } from '@angular/core';
import { Router } from '@angular/router';
import { Subject } from 'rxjs';
import { Toasts } from '../ui/toasts';
import { ApiService } from './api.service';
import { AuthService } from './auth.service';
import { EvenementTempsReel } from './models';
import { NotificationsService } from './notifications.service';

/** Délai avant de retenter un abonnement refusé ou un hub injoignable. */
const NOUVEL_ESSAI_MS = 30_000;
/** Marge avant l'expiration du jeton d'abonnement pour le renouveler. */
const MARGE_RENOUVELLEMENT_MS = 5 * 60_000;

const TITRES: Record<EvenementTempsReel['type'], string> = {
  inactif: 'Appareil inactif',
  retabli: 'Appareil rétabli',
  alerte: 'Alerte du téléphone',
  alerte_levee: 'Alerte levée',
  demarre: 'Écoute démarrée',
  arrete: 'Écoute arrêtée',
  enrole: 'Téléphone enrôlé',
  revoque: 'Téléphone révoqué',
};

export type EtatConnexion = 'deconnecte' | 'connexion' | 'connecte' | 'indisponible';

/**
 * Alertes en temps réel des appareils, poussées par le hub Mercure.
 *
 * Après connexion, le backoffice demande un abonnement (cookie d'autorisation posé par l'API), puis écoute
 * le sujet des appareils. Chaque événement affiche un toast, rafraîchit la cloche et, si l'onglet est en
 * arrière-plan et que l'utilisateur l'a autorisé, une notification du navigateur.
 */
@Injectable({ providedIn: 'root' })
export class TempsReelService {
  private readonly api = inject(ApiService);
  private readonly auth = inject(AuthService);
  private readonly toasts = inject(Toasts);
  private readonly notifs = inject(NotificationsService);
  private readonly router = inject(Router);

  readonly etat = signal<EtatConnexion>('deconnecte');
  readonly permission = signal<NotificationPermission | 'non-supportee'>(
    typeof Notification === 'undefined' ? 'non-supportee' : Notification.permission,
  );
  /** Flux des événements reçus, pour les pages qui se mettent à jour en direct. */
  readonly evenements$ = new Subject<EvenementTempsReel>();

  private source: EventSource | null = null;
  private minuterie: ReturnType<typeof setTimeout> | null = null;
  private actif = false;

  demarrer(): void {
    if (this.actif) {
      return;
    }
    this.actif = true;
    this.abonner();
  }

  arreter(): void {
    this.actif = false;
    this.fermer();
    this.etat.set('deconnecte');
  }

  async demanderPermission(): Promise<void> {
    if (typeof Notification === 'undefined') {
      return;
    }
    this.permission.set(await Notification.requestPermission());
  }

  private async abonner(): Promise<void> {
    this.fermer();
    if (!this.actif || !this.auth.connecte()) {
      return;
    }
    this.etat.set('connexion');
    try {
      const a = await this.api.abonnementTempsReel();
      if (!this.actif) {
        return;
      }
      if (!a.actif || !a.hub || !a.sujets?.length) {
        this.etat.set('indisponible');
        return;
      }
      const url = a.hub + '?' + a.sujets.map((s) => 'topic=' + encodeURIComponent(s)).join('&');
      const source = new EventSource(url, { withCredentials: true });
      source.onopen = () => this.etat.set('connecte');
      source.onmessage = (m) => this.recevoir(m.data);
      source.onerror = () => {
        // EventSource se reconnecte seul après une coupure ; s'il abandonne (cookie expiré, hub arrêté), on se réabonne.
        if (source.readyState === EventSource.CLOSED) {
          this.planifier(NOUVEL_ESSAI_MS);
        } else {
          this.etat.set('connexion');
        }
      };
      this.source = source;
      const expire = a.expire ? Date.parse(a.expire) - Date.now() - MARGE_RENOUVELLEMENT_MS : 0;
      if (expire > 0) {
        this.planifier(expire);
      }
    } catch {
      this.planifier(NOUVEL_ESSAI_MS);
    }
  }

  private planifier(delai: number): void {
    if (this.minuterie) {
      clearTimeout(this.minuterie);
    }
    if (this.source?.readyState === EventSource.CLOSED || !this.source) {
      this.etat.set('connexion');
    }
    this.minuterie = setTimeout(() => {
      this.minuterie = null;
      this.abonner();
    }, delai);
  }

  private fermer(): void {
    this.source?.close();
    this.source = null;
    if (this.minuterie) {
      clearTimeout(this.minuterie);
      this.minuterie = null;
    }
  }

  private recevoir(donnees: string): void {
    let e: EvenementTempsReel;
    try {
      e = JSON.parse(donnees) as EvenementTempsReel;
    } catch {
      return;
    }
    this.evenements$.next(e);
    this.notifs.actualiser();

    // Démarrages et arrêts volontaires : seule la page Appareils se met à jour, pas de toast.
    if (e.type === 'demarre' || e.type === 'arrete') {
      return;
    }
    const titre = `${TITRES[e.type]} — ${e.appareil.nom}`;
    const type = e.niveau === 'erreur' ? 'erreur' : e.niveau === 'alerte' ? 'alerte' : e.niveau === 'succes' ? 'succes' : 'info';
    this.toasts.annonce(type, titre, e.message, '/appareils');

    if (this.permission() === 'granted' && document.visibilityState !== 'visible' && (e.niveau === 'erreur' || e.niveau === 'alerte' || e.type === 'retabli')) {
      const n = new Notification(`LAB REC — ${titre}`, { body: e.message, tag: `appareil-${e.appareil.id}`, icon: 'favicon.svg' });
      n.onclick = () => {
        window.focus();
        this.router.navigateByUrl('/appareils');
        n.close();
      };
    }
  }
}
