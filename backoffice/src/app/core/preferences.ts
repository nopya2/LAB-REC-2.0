import { Injectable, signal } from '@angular/core';

export type Theme = 'light' | 'dark';

const CLE_THEME = 'labrec.theme';
const CLE_BARRE = 'labrec.barre';

/**
 * Préférences d'affichage gardées dans le navigateur : thème clair/sombre et barre latérale repliée.
 * L'état initial est posé sur <html> par le script de index.html, avant le premier rendu.
 */
@Injectable({ providedIn: 'root' })
export class Preferences {
  private readonly html = document.documentElement;

  readonly theme = signal<Theme>(this.html.getAttribute('data-bs-theme') === 'dark' ? 'dark' : 'light');
  readonly barreRepliee = signal(this.html.getAttribute('data-bs-sidebar')?.startsWith('folded') ?? false);

  basculerTheme(): void {
    const t: Theme = this.theme() === 'dark' ? 'light' : 'dark';
    this.html.setAttribute('data-bs-theme', t);
    localStorage.setItem(CLE_THEME, t);
    this.theme.set(t);
  }

  /** Repliée : seules les icônes restent, la barre se déplie au survol (mode « folded-hover » de Tabler). */
  basculerBarre(): void {
    const repliee = !this.barreRepliee();
    if (repliee) {
      this.html.setAttribute('data-bs-sidebar', 'folded-hover');
    } else {
      this.html.removeAttribute('data-bs-sidebar');
    }
    localStorage.setItem(CLE_BARRE, repliee ? 'repliee' : 'depliee');
    this.barreRepliee.set(repliee);
  }
}
