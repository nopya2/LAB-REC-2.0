import { Injectable, computed, inject, signal } from '@angular/core';
import { Router } from '@angular/router';
import { ApiService } from './api.service';
import { AuthService } from './auth.service';
import { Notification } from './models';

const PERIODE_MS = 60_000;

/**
 * Cloche du backoffice : interroge /api/notifications chaque minute tant que la page est ouverte.
 * Les identifiants déjà lus sont gardés par utilisateur dans le localStorage.
 */
@Injectable({ providedIn: 'root' })
export class NotificationsService {
  private readonly api = inject(ApiService);
  private readonly auth = inject(AuthService);
  private readonly router = inject(Router);

  readonly liste = signal<Notification[]>([]);
  private readonly lues = signal<Set<string>>(new Set());
  readonly nonLues = computed(() => this.liste().filter((n) => !this.lues().has(n.id)).length);
  private minuterie: ReturnType<typeof setInterval> | null = null;

  estLue(n: Notification): boolean {
    return this.lues().has(n.id);
  }

  demarrer(): void {
    if (this.minuterie) {
      return;
    }
    this.lues.set(new Set(JSON.parse(localStorage.getItem(this.cle()) ?? '[]')));
    this.actualiser();
    this.minuterie = setInterval(() => this.actualiser(), PERIODE_MS);
  }

  arreter(): void {
    if (this.minuterie) {
      clearInterval(this.minuterie);
      this.minuterie = null;
    }
    this.liste.set([]);
  }

  async actualiser(): Promise<void> {
    if (!this.auth.connecte()) {
      return;
    }
    try {
      this.liste.set((await this.api.notifications()).notifications);
    } catch {
      // Silencieux : la cloche ne doit pas inonder l'écran de toasts si le serveur est momentanément absent.
    }
  }

  ouvrir(n: Notification): void {
    this.marquer([n.id]);
    this.router.navigateByUrl(n.lien);
  }

  toutMarquerLu(): void {
    this.marquer(this.liste().map((n) => n.id));
  }

  private marquer(ids: string[]): void {
    // On ne garde que les identifiants encore d'actualité, plus ceux qu'on marque : la liste ne grossit pas indéfiniment.
    const actuels = new Set(this.liste().map((n) => n.id));
    const s = new Set([...this.lues()].filter((id) => actuels.has(id)));
    ids.forEach((id) => s.add(id));
    this.lues.set(s);
    localStorage.setItem(this.cle(), JSON.stringify([...s]));
  }

  private cle(): string {
    return `labrec.notifications.lues.${this.auth.profil()?.id ?? 0}`;
  }
}
