import { Component, computed, input, signal } from '@angular/core';
import { DecimalPipe } from '@angular/common';
import { ORIGINES, Repertoire } from '../core/models';
import { Barre, BarresComponent } from './barres.component';

interface Segment {
  cle: string;
  libelle: string;
  valeur: number;
  part: number;
  couleur: string;
}

/**
 * Répertoire diffusé : part du national et de l'étranger (barre 100 % empilée, segments séparés de 2 px,
 * légende avec valeurs), puis classements des genres et des langues (une seule teinte). Les œuvres
 * non renseignées sont en gris neutre, à part, pour montrer ce qu'il reste à classer.
 */
@Component({
  selector: 'lr-repertoire',
  standalone: true,
  imports: [DecimalPipe, BarresComponent],
  template: `
    @if (total() === 0) {
      <div class="text-secondary">Aucune diffusion comptée sur la période.</div>
    } @else {
      <div class="d-flex align-items-baseline gap-2 mb-2">
        <span class="h1 mb-0">{{ partNational() | number: '1.0-0' }} %</span>
        <span class="text-secondary">des diffusions classées sont du répertoire national</span>
      </div>
      <div class="pile" role="img" [attr.aria-label]="resumeTexte()">
        @for (s of segments(); track s.cle) {
          <div class="seg" [style.flex-grow]="s.valeur" [style.background]="s.couleur" [class.actif]="survol() === s.cle"
               (mouseenter)="survol.set(s.cle)" (mouseleave)="survol.set(null)"></div>
        }
        @if (survol(); as c) {
          @let s = segment(c);
          @if (s) { <div class="bulle"><strong>{{ s.libelle }}</strong><br />{{ s.valeur | number }} diffusions · {{ s.part | number: '1.0-0' }} %</div> }
        }
      </div>
      <ul class="legende list-unstyled d-flex flex-wrap gap-3 mt-2 mb-0">
        @for (s of segments(); track s.cle) {
          <li class="d-flex align-items-center gap-2" (mouseenter)="survol.set(s.cle)" (mouseleave)="survol.set(null)">
            <span class="pastille" [style.background]="s.couleur"></span>
            <span>{{ s.libelle }}</span>
            <span class="text-secondary">{{ s.valeur | number }} · {{ s.part | number: '1.0-0' }} %</span>
          </li>
        }
      </ul>

      <div class="row g-4 mt-1">
        <div class="col-md-6">
          <div class="subheader mb-2">Genres</div>
          <lr-barres [items]="genres()" />
          @if (sansGenre() > 0) { <div class="text-secondary small mt-2">{{ sansGenre() | number }} diffusion(s) d'œuvres sans genre renseigné.</div> }
        </div>
        <div class="col-md-6">
          <div class="subheader mb-2">Langues</div>
          <lr-barres [items]="langues()" />
          @if (sansLangue() > 0) { <div class="text-secondary small mt-2">{{ sansLangue() | number }} diffusion(s) d'œuvres sans langue renseignée.</div> }
        </div>
      </div>
    }
  `,
  styles: `
    .pile { position: relative; display: flex; gap: 2px; height: 22px; }
    .seg { min-width: 4px; height: 100%; transition: opacity .15s; }
    .seg:first-child { border-radius: 4px 0 0 4px; }
    .seg:last-child { border-radius: 0 4px 4px 0; }
    .seg:only-child { border-radius: 4px; }
    .pile:hover .seg:not(.actif) { opacity: .55; }
    .pastille { width: 12px; height: 12px; border-radius: 3px; flex: none; }
    .legende li { cursor: default; font-size: .875rem; }
    .bulle { position: absolute; bottom: calc(100% + 6px); left: 50%; transform: translateX(-50%); background: #1d2430; color: #fff; font-size: 12px; padding: 6px 10px; border-radius: 6px; pointer-events: none; white-space: nowrap; z-index: 2; }
  `,
})
export class RepertoireComponent {
  readonly donnees = input<Repertoire | null>(null);
  readonly survol = signal<string | null>(null);

  readonly total = computed(() => (this.donnees()?.origines ?? []).reduce((t, o) => t + o.diffusions, 0));

  readonly segments = computed<Segment[]>(() => {
    const o = this.donnees()?.origines ?? [];
    const total = this.total() || 1;
    const val = (k: string | null) => o.find((x) => x.origine === k)?.diffusions ?? 0;
    return [
      { cle: 'national', libelle: ORIGINES.national, valeur: val('national'), couleur: 'var(--lr-cat-1)' },
      { cle: 'etranger', libelle: ORIGINES.etranger, valeur: val('etranger'), couleur: 'var(--lr-cat-2)' },
      { cle: 'inconnu', libelle: 'Non renseignée', valeur: val(null), couleur: 'var(--lr-non-renseigne)' },
    ]
      .filter((s) => s.valeur > 0)
      .map((s) => ({ ...s, part: (100 * s.valeur) / total }));
  });

  /** Part du national parmi les diffusions dont l'origine est connue. */
  readonly partNational = computed(() => {
    const s = this.segments();
    const n = s.find((x) => x.cle === 'national')?.valeur ?? 0;
    const e = s.find((x) => x.cle === 'etranger')?.valeur ?? 0;
    return n + e > 0 ? (100 * n) / (n + e) : 0;
  });

  readonly resumeTexte = computed(() => this.segments().map((s) => `${s.libelle} : ${s.valeur} (${Math.round(s.part)} %)`).join(', '));

  readonly genres = computed<Barre[]>(() => this.classement(this.donnees()?.genres ?? []));
  readonly langues = computed<Barre[]>(() => this.classement(this.donnees()?.langues ?? []));
  readonly sansGenre = computed(() => this.donnees()?.genres.find((g) => g.code === null)?.diffusions ?? 0);
  readonly sansLangue = computed(() => this.donnees()?.langues.find((g) => g.code === null)?.diffusions ?? 0);

  segment(cle: string): Segment | undefined {
    return this.segments().find((s) => s.cle === cle);
  }

  private classement(lignes: { code: string | null; libelle: string | null; diffusions: number }[]): Barre[] {
    return lignes
      .filter((l) => l.code !== null)
      .slice(0, 6)
      .map((l) => ({ libelle: l.libelle ?? l.code!, valeur: l.diffusions }));
  }
}
