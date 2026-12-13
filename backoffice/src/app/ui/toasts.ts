import { Component, Injectable, inject, signal } from '@angular/core';
import { messageErreur } from '../core/auth.interceptor';

export interface Toast {
  id: number;
  type: 'succes' | 'erreur' | 'info';
  message: string;
}

/** Notifications éphémères (toasts Tabler), affichées en haut à droite. */
@Injectable({ providedIn: 'root' })
export class Toasts {
  readonly liste = signal<Toast[]>([]);
  private suivant = 1;

  succes(message: string): void {
    this.ajouter('succes', message, 4000);
  }

  info(message: string): void {
    this.ajouter('info', message, 4000);
  }

  /** Accepte un message ou une erreur HTTP (le détail renvoyé par l'API est extrait). */
  erreur(e: unknown): void {
    this.ajouter('erreur', typeof e === 'string' ? e : messageErreur(e), 7000);
  }

  fermer(id: number): void {
    this.liste.update((l) => l.filter((t) => t.id !== id));
  }

  private ajouter(type: Toast['type'], message: string, duree: number): void {
    const id = this.suivant++;
    this.liste.update((l) => [...l.slice(-3), { id, type, message }]);
    setTimeout(() => this.fermer(id), duree);
  }
}

@Component({
  selector: 'lr-toasts',
  standalone: true,
  template: `
    <div class="toast-container position-fixed top-0 end-0 p-3">
      @for (t of toasts.liste(); track t.id) {
        <div class="toast show" role="alert" aria-live="assertive">
          <div class="toast-header">
            <i class="ti me-2" [class]="icone(t)"></i>
            <strong class="me-auto">{{ t.type === 'erreur' ? 'Erreur' : t.type === 'succes' ? 'C\\'est fait' : 'Information' }}</strong>
            <button type="button" class="btn-close" aria-label="Fermer" (click)="toasts.fermer(t.id)"></button>
          </div>
          <div class="toast-body">{{ t.message }}</div>
        </div>
      }
    </div>
  `,
  styles: `.toast-container { z-index: 2000; }`,
})
export class ToastsComponent {
  readonly toasts = inject(Toasts);

  icone(t: Toast): string {
    return t.type === 'erreur' ? 'ti ti-alert-circle text-danger' : t.type === 'succes' ? 'ti ti-circle-check text-success' : 'ti ti-info-circle text-primary';
  }
}
