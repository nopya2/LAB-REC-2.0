import { Component, OnDestroy, OnInit, computed, inject, signal } from '@angular/core';
import { NgTemplateOutlet } from '@angular/common';
import { NavigationEnd, Router, RouterLink, RouterLinkActive, RouterOutlet } from '@angular/router';
import { Subscription, filter } from 'rxjs';
import { AuthService } from '../core/auth.service';
import { Notification } from '../core/models';
import { NotificationsService } from '../core/notifications.service';
import { TempsReelService } from '../core/temps-reel.service';
import { Preferences } from '../core/preferences';
import { CompteDialogComponent } from '../pages/compte-dialog.component';
import { Dialogue } from '../ui/dialogue';
import { Toasts } from '../ui/toasts';

interface Lien {
  route: string;
  libelle: string;
  icone: string;
  admin?: boolean;
  /** Actif seulement sur cette route exacte (pas sur ses sous-routes). */
  exact?: boolean;
}

/** Entrée du menu : un lien, ou un groupe thématique dépliable. */
interface Entree {
  id?: string;
  route?: string;
  libelle: string;
  icone: string;
  admin?: boolean;
  liens?: Lien[];
}

const COULEURS_NIVEAU: Record<Notification['niveau'], string> = {
  info: 'bg-primary-lt',
  alerte: 'bg-orange-lt',
  erreur: 'bg-red-lt',
  succes: 'bg-green-lt',
};

/** Mise en page Tabler « vertical » : barre latérale sombre repliable, en-tête avec thème, notifications et compte. */
@Component({
  selector: 'lr-shell',
  standalone: true,
  imports: [RouterOutlet, RouterLink, RouterLinkActive, NgTemplateOutlet],
  template: `
    <div class="page">
      <aside class="navbar navbar-vertical navbar-expand-lg" data-bs-theme="dark">
        <div class="container-fluid">
          <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#menu-lateral" aria-controls="menu-lateral" aria-expanded="false" aria-label="Afficher le menu">
            <span class="navbar-toggler-icon"></span>
          </button>
          <div class="navbar-brand navbar-brand-autodark lr-entete-barre">
            <a routerLink="/tableau-de-bord" class="lr-marque">
              <svg viewBox="0 0 108 108" width="32" height="32" aria-hidden="true"><circle cx="54" cy="54" r="50" fill="#E8731A" fill-opacity=".18"/><path fill="#E8731A" d="M28 46h6v16h-6zM40 36h6v36h-6zM52 26h6v56h-6zM64 38h6v32h-6zM76 48h6v12h-6z"/></svg>
              <span class="nom">LAB REC <span class="sous">Droits d'auteur · Gabon</span></span>
            </a>
            <button type="button" class="btn btn-icon btn-sm btn-ghost-light lr-epingle d-none d-lg-inline-flex"
                    (click)="pref.basculerBarre()" [attr.aria-pressed]="!pref.barreRepliee()"
                    [title]="pref.barreRepliee() ? 'Garder le menu déplié' : 'Replier le menu (icônes seules)'"
                    [attr.aria-label]="pref.barreRepliee() ? 'Garder le menu déplié' : 'Replier le menu'">
              <i class="ti icon" [class.ti-circle-dot]="!pref.barreRepliee()" [class.ti-circle]="pref.barreRepliee()"></i>
            </button>
          </div>
          <div class="navbar-nav flex-row d-lg-none">
            <ng-container *ngTemplateOutlet="actions" />
          </div>
          <div class="collapse navbar-collapse" id="menu-lateral">
            <ul class="navbar-nav pt-lg-3">
              @for (e of menu(); track e.libelle) {
                @if (e.liens) {
                  <li class="nav-item dropdown" [class.active]="contientActif(e)">
                    <a class="nav-link dropdown-toggle" href="#" role="button" [class.show]="estOuvert(e)" [attr.aria-expanded]="estOuvert(e)"
                       [attr.aria-controls]="'menu-' + e.id" [title]="e.libelle" (click)="$event.preventDefault(); basculer(e)">
                      <span class="nav-link-icon d-md-none d-lg-inline-block"><i class="ti {{ e.icone }} icon"></i></span>
                      <span class="nav-link-title">{{ e.libelle }}</span>
                    </a>
                    <div class="dropdown-menu" [id]="'menu-' + e.id" [class.show]="estOuvert(e)">
                      @for (l of e.liens; track l.route) {
                        <a class="dropdown-item" [routerLink]="l.route" routerLinkActive="active" [routerLinkActiveOptions]="{ exact: !!l.exact }">
                          <i class="ti {{ l.icone }} icon dropdown-item-icon"></i>{{ l.libelle }}
                        </a>
                      }
                    </div>
                  </li>
                } @else {
                  <li class="nav-item" routerLinkActive="active">
                    <a class="nav-link" [routerLink]="e.route" [title]="e.libelle">
                      <span class="nav-link-icon d-md-none d-lg-inline-block"><i class="ti {{ e.icone }} icon"></i></span>
                      <span class="nav-link-title">{{ e.libelle }}</span>
                    </a>
                  </li>
                }
              }
            </ul>
          </div>
        </div>
      </aside>

      <header class="navbar navbar-expand-md d-none d-lg-flex d-print-none">
        <div class="container-xl">
          <div class="navbar-nav flex-row align-items-center order-md-last ms-auto">
            <ng-container *ngTemplateOutlet="actions" />
          </div>
        </div>
      </header>

      <div class="page-wrapper">
        <router-outlet />
        <footer class="footer footer-transparent d-print-none">
          <div class="container-xl text-secondary small">LAB REC — comptage des diffusions musicales pour le recouvrement des droits d'auteur.</div>
        </footer>
      </div>
    </div>

    <ng-template #actions>
      <!-- Thème clair / sombre -->
      <div class="nav-item me-1">
        <a href="#" class="nav-link px-2" (click)="$event.preventDefault(); pref.basculerTheme()"
           [title]="pref.theme() === 'dark' ? 'Thème sombre — passer en clair' : 'Thème clair — passer en sombre'"
           [attr.aria-label]="pref.theme() === 'dark' ? 'Passer en thème clair' : 'Passer en thème sombre'">
          <i class="ti icon" [class.ti-sun]="pref.theme() === 'light'" [class.ti-moon]="pref.theme() === 'dark'"></i>
        </a>
      </div>

      <!-- Notifications -->
      <div class="nav-item dropdown me-2">
        <a href="#" class="nav-link px-2 lr-cloche" data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-label="Notifications"
           (click)="$event.preventDefault(); notifs.actualiser()">
          <i class="ti ti-bell icon"></i>
          @if (notifs.nonLues() > 0) { <span class="lr-pastille"><span class="visually-hidden">{{ notifs.nonLues() }} non lue(s)</span></span> }
        </a>
        <div class="dropdown-menu dropdown-menu-arrow dropdown-menu-end dropdown-menu-card lr-menu-notifs">
          <div class="card">
            <div class="card-header d-flex align-items-center">
              <h3 class="card-title">Notifications</h3>
              @if (notifs.nonLues() > 0) { <span class="badge bg-red-lt ms-2">{{ notifs.nonLues() }}</span> }
              @if (notifs.liste().length) {
                <a href="#" class="ms-auto small" (click)="$event.preventDefault(); notifs.toutMarquerLu()">Tout marquer comme lu</a>
              }
            </div>
            <div class="px-3 py-2 border-bottom small d-flex align-items-center gap-2 text-secondary">
              @switch (tempsReel.etat()) {
                @case ('connecte') { <span class="status-dot status-dot-animated status-green"></span>Alertes des appareils en temps réel }
                @case ('connexion') { <span class="status-dot status-yellow"></span>Connexion au temps réel… }
                @default { <span class="status-dot status-secondary"></span>Temps réel indisponible : la cloche se met à jour chaque minute }
              }
            </div>
            @if (tempsReel.permission() === 'default') {
              <div class="px-3 py-2 border-bottom small d-flex align-items-center">
                <i class="ti ti-bell-ringing me-2 text-primary"></i>
                <span class="me-auto">Être prévenu même quand l'onglet est en arrière-plan</span>
                <button type="button" class="btn btn-sm btn-primary ms-2" (click)="tempsReel.demanderPermission()">Activer</button>
              </div>
            }
            <div class="list-group list-group-flush list-group-hoverable lr-liste-notifs">
              @for (n of notifs.liste(); track n.id) {
                <a href="#" class="list-group-item" (click)="$event.preventDefault(); notifs.ouvrir(n)">
                  <div class="row align-items-center g-3">
                    <div class="col-auto"><span class="avatar avatar-sm {{ couleur(n) }}"><i class="ti {{ n.icone }} icon"></i></span></div>
                    <div class="col text-truncate">
                      <div class="d-flex align-items-center">
                        <span class="text-body" [class.fw-bold]="!notifs.estLue(n)">{{ n.titre }}</span>
                        <span class="ms-auto text-secondary small ps-2">{{ depuis(n.date) }}</span>
                      </div>
                      <div class="text-secondary small text-wrap">{{ n.texte }}</div>
                    </div>
                    <div class="col-auto lr-point">
                      @if (!notifs.estLue(n)) { <span class="status-dot status-dot-animated status-red d-block" title="Non lue"></span> }
                    </div>
                  </div>
                </a>
              } @empty {
                <div class="empty py-4">
                  <div class="empty-icon"><i class="ti ti-bell-check icon"></i></div>
                  <p class="empty-title">Rien à signaler</p>
                  <p class="empty-subtitle text-secondary">Appareils, catalogue et diffusions sont à jour.</p>
                </div>
              }
            </div>
          </div>
        </div>
      </div>

      <!-- Compte -->
      <div class="nav-item dropdown">
        <a href="#" class="nav-link d-flex lh-1 p-0 px-2" data-bs-toggle="dropdown" aria-label="Menu utilisateur" (click)="$event.preventDefault()">
          <span class="avatar avatar-sm" [class.bg-orange-lt]="auth.estAdmin()" [class.bg-primary-lt]="!auth.estAdmin()">{{ initiales() }}</span>
          <div class="d-none d-xl-block ps-2">
            <div>{{ auth.profil()?.nom }}</div>
            <div class="mt-1 small text-secondary">{{ auth.estAdmin() ? 'Administrateur' : 'Agent' }}</div>
          </div>
        </a>
        <div class="dropdown-menu dropdown-menu-end dropdown-menu-arrow">
          <div class="dropdown-header text-transform-none">
            <div class="fw-medium text-body">{{ auth.profil()?.nom }}</div>
            <div class="text-secondary">{{ auth.profil()?.email }}</div>
          </div>
          <a href="#" class="dropdown-item" (click)="$event.preventDefault(); ouvrirCompte()"><i class="ti ti-user-circle icon dropdown-item-icon"></i>Mon compte</a>
          <a href="#" class="dropdown-item" (click)="$event.preventDefault(); pref.basculerTheme()">
            <i class="ti icon dropdown-item-icon" [class.ti-moon]="pref.theme() === 'light'" [class.ti-sun]="pref.theme() === 'dark'"></i>
            {{ pref.theme() === 'dark' ? 'Thème clair' : 'Thème sombre' }}
          </a>
          <a href="/api/docs" target="_blank" rel="noopener" class="dropdown-item"><i class="ti ti-api icon dropdown-item-icon"></i>Documentation de l'API</a>
          @if (auth.estAdmin()) {
            <a routerLink="/reglages" class="dropdown-item"><i class="ti ti-adjustments icon dropdown-item-icon"></i>Réglages</a>
          }
          <div class="dropdown-divider"></div>
          <a href="#" class="dropdown-item text-danger" (click)="$event.preventDefault(); deconnecter()"><i class="ti ti-logout icon dropdown-item-icon"></i>Se déconnecter</a>
        </div>
      </div>
    </ng-template>
  `,
})
export class ShellComponent implements OnInit, OnDestroy {
  readonly auth = inject(AuthService);
  readonly pref = inject(Preferences);
  readonly notifs = inject(NotificationsService);
  readonly tempsReel = inject(TempsReelService);
  private readonly dialogue = inject(Dialogue);
  private readonly toasts = inject(Toasts);

  private readonly router = inject(Router);

  private readonly tous: Entree[] = [
    { route: '/tableau-de-bord', libelle: 'Tableau de bord', icone: 'ti-chart-bar' },
    { route: '/diffusions', libelle: 'Diffusions', icone: 'ti-playlist' },
    {
      id: 'catalogue', libelle: 'Catalogue', icone: 'ti-music', liens: [
        { route: '/catalogue', libelle: 'Œuvres', icone: 'ti-vinyl' },
        { route: '/ayants-droit', libelle: 'Ayants droit', icone: 'ti-id-badge-2' },
        { route: '/cles', libelle: 'Clés de répartition', icone: 'ti-chart-pie' },
      ],
    },
    {
      id: 'terrain', libelle: 'Terrain', icone: 'ti-map-pin', liens: [
        { route: '/lieux', libelle: 'Lieux', icone: 'ti-building-store' },
        { route: '/appareils', libelle: 'Appareils', icone: 'ti-device-mobile' },
        { route: '/couverture', libelle: 'Couverture', icone: 'ti-clock-check' },
      ],
    },
    {
      id: 'redevances', libelle: 'Redevances', icone: 'ti-coins', liens: [
        { route: '/redevances', libelle: 'Synthèse', icone: 'ti-report-money', exact: true },
        { route: '/redevances/avis', libelle: 'Avis & paiements', icone: 'ti-file-invoice' },
        { route: '/redevances/repartitions', libelle: 'Répartitions', icone: 'ti-arrows-split-2' },
        { route: '/redevances/baremes', libelle: 'Barèmes', icone: 'ti-list-numbers' },
        { route: '/redevances/simulateur', libelle: 'Simulateur', icone: 'ti-calculator' },
      ],
    },
    {
      id: 'administration', libelle: 'Administration', icone: 'ti-shield-lock', admin: true, liens: [
        { route: '/utilisateurs', libelle: 'Utilisateurs', icone: 'ti-users' },
        { route: '/reglages', libelle: 'Réglages', icone: 'ti-adjustments' },
        { route: '/referentiels', libelle: 'Référentiels', icone: 'ti-list-details' },
        { route: '/journal', libelle: 'Journal d\'audit', icone: 'ti-history' },
      ],
    },
  ];

  readonly menu = computed(() => this.tous.filter((e) => !e.admin || this.auth.estAdmin()));

  /** Groupes dépliés (celui de la page courante l'est automatiquement). */
  private readonly ouverts = signal<ReadonlySet<string>>(new Set());
  private readonly url = signal(this.router.url);
  private navigation?: Subscription;

  estOuvert(e: Entree): boolean {
    return this.ouverts().has(e.id!);
  }

  contientActif(e: Entree): boolean {
    const u = this.url().split('?')[0];
    return (e.liens ?? []).some((l) => u === l.route || (!l.exact && u.startsWith(l.route + '/')));
  }

  basculer(e: Entree): void {
    this.ouverts.update((s) => {
      const n = new Set(s);
      if (n.has(e.id!)) n.delete(e.id!);
      else n.add(e.id!);
      return n;
    });
  }

  private ouvrirGroupeCourant(): void {
    const g = this.tous.find((e) => this.contientActif(e));
    if (g?.id && !this.ouverts().has(g.id)) {
      this.ouverts.update((s) => new Set([...s, g.id!]));
    }
  }

  readonly initiales = computed(() =>
    (this.auth.profil()?.nom ?? '?').split(/\s+/).map((m) => m[0] ?? '').join('').slice(0, 2).toUpperCase(),
  );

  ngOnInit(): void {
    this.notifs.demarrer();
    this.tempsReel.demarrer();
    this.ouvrirGroupeCourant();
    this.navigation = this.router.events.pipe(filter((e) => e instanceof NavigationEnd)).subscribe((e) => {
      this.url.set((e as NavigationEnd).urlAfterRedirects);
      this.ouvrirGroupeCourant();
    });
  }

  ngOnDestroy(): void {
    this.notifs.arreter();
    this.tempsReel.arreter();
    this.navigation?.unsubscribe();
  }

  couleur(n: Notification): string {
    return COULEURS_NIVEAU[n.niveau] ?? 'bg-secondary-lt';
  }

  /** « à l'instant », « il y a 5 min », « il y a 3 h », puis « il y a 2 j ». */
  depuis(iso: string): string {
    const s = Math.max(0, (Date.now() - Date.parse(iso)) / 1000);
    if (s < 60) return "à l'instant";
    if (s < 3600) return `il y a ${Math.floor(s / 60)} min`;
    if (s < 86400) return `il y a ${Math.floor(s / 3600)} h`;
    return `il y a ${Math.floor(s / 86400)} j`;
  }

  async ouvrirCompte(): Promise<void> {
    if (await this.dialogue.ouvrir<boolean>(CompteDialogComponent, null, 'md')) {
      this.toasts.succes('Compte mis à jour.');
    }
  }

  deconnecter(): void {
    this.notifs.arreter();
    this.tempsReel.arreter();
    this.auth.deconnecter();
  }
}
