import { Component, computed, input, signal } from '@angular/core';
import { DecimalPipe } from '@angular/common';
import { RouterLink } from '@angular/router';

export interface Barre {
  libelle: string;
  sous?: string;
  valeur: number;
  detail?: string;
  /** Lien vers la fiche (œuvre, lieu) : le libellé devient cliquable. */
  lien?: string;
}

/**
 * Barres horizontales à une seule série (classements) : une seule teinte, barres fines
 * ancrées à gauche avec l'extrémité de donnée arrondie, valeur en libellé direct
 * (le libellé tient lieu de tableau), info-bulle au survol de toute la ligne.
 */
@Component({
  selector: 'lr-barres',
  standalone: true,
  imports: [DecimalPipe, RouterLink],
  template: `
    @if (items().length === 0) {
      <div class="vide">{{ vide() }}</div>
    } @else {
      <ol class="liste" role="list">
        @for (b of items(); track $index) {
          <li class="ligne" (mouseenter)="survol.set($index)" (mouseleave)="survol.set(null)" [class.survol]="survol() === $index">
            <div class="noms">
              @if (b.lien) { <a class="libelle" [routerLink]="b.lien">{{ b.libelle }}</a> } @else { <span class="libelle">{{ b.libelle }}</span> }
              @if (b.sous) { <span class="sous">{{ b.sous }}</span> }
            </div>
            <div class="piste">
              <div class="barre" [style.width.%]="(b.valeur / max()) * 100"></div>
              <span class="valeur">{{ b.valeur | number: '1.0-0' }}</span>
            </div>
            @if (survol() === $index && b.detail) {
              <div class="bulle" role="tooltip">
                <strong>{{ b.libelle }}</strong><br />{{ b.valeur | number: '1.0-0' }} {{ unite() }}<br /><span>{{ b.detail }}</span>
              </div>
            }
          </li>
        }
      </ol>
    }
  `,
  styles: `
    .liste { list-style: none; margin: 0; padding: 0; display: flex; flex-direction: column; gap: 2px; }
    .ligne { position: relative; display: grid; grid-template-columns: minmax(140px, 40%) 1fr; gap: 12px; align-items: center; padding: 6px 8px; border-radius: 6px; cursor: default; }
    .ligne.survol { background: var(--lr-survol); }
    .noms { min-width: 0; display: flex; flex-direction: column; }
    .libelle { font-size: 13px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .sous { font-size: 11px; color: var(--lr-texte-2); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .piste { display: flex; align-items: center; gap: 8px; border-left: 1px solid var(--lr-grille); height: 22px; }
    .barre { height: 14px; min-width: 2px; background: var(--lr-barre); border-radius: 0 4px 4px 0; }
    .valeur { font-size: 12px; font-variant-numeric: tabular-nums; color: var(--lr-texte); }
    .bulle { position: absolute; z-index: 5; left: 40%; top: 100%; margin-top: 2px; background: #1d2430; color: #fff; font-size: 12px; padding: 8px 10px; border-radius: 6px; pointer-events: none; box-shadow: 0 4px 12px rgba(0,0,0,.2); white-space: nowrap;
      span { color: #c9d1da; } }
  `,
})
export class BarresComponent {
  readonly items = input<Barre[]>([]);
  readonly unite = input('diffusions');
  readonly vide = input('Aucune donnée sur la période.');
  readonly survol = signal<number | null>(null);
  readonly max = computed(() => Math.max(1, ...this.items().map((b) => b.valeur)));
}
