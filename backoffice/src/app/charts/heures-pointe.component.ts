import { Component, computed, input, signal } from '@angular/core';

export interface CaseHoraire {
  /** 1 = lundi … 7 = dimanche. */
  jour: number;
  heure: number;
  diffusions: number;
}

const JOURS = ['Lundi', 'Mardi', 'Mercredi', 'Jeudi', 'Vendredi', 'Samedi', 'Dimanche'];

/**
 * Heures de pointe : grille jours × heures (heure de Libreville). Une seule teinte, du clair au foncé
 * selon le nombre de diffusions ; cases vides en gris neutre ; info-bulle au survol ; tableau masqué
 * pour les lecteurs d'écran.
 */
@Component({
  selector: 'lr-heures-pointe',
  standalone: true,
  template: `
    @if (total() === 0) {
      <div class="vide">Aucune diffusion sur la période.</div>
    } @else {
      <div class="grille" role="img" [attr.aria-label]="resume()">
        <span></span>
        @for (h of heures; track h) { <span class="axe-h">{{ h % 3 === 0 ? h + 'h' : '' }}</span> }
        @for (j of jours; track j; let ji = $index) {
          <span class="axe-j">{{ j.slice(0, 3) }}</span>
          @for (h of heures; track h) {
            <span class="case" [style.background]="couleur(ji + 1, h)" (mouseenter)="survol.set({ jour: ji + 1, heure: h })" (mouseleave)="survol.set(null)"></span>
          }
        }
      </div>
      <div class="pied">
        <span class="text-secondary small">{{ resume() }}</span>
        <span class="echelle small text-secondary">moins <span class="degrade"></span> plus</span>
      </div>
      @if (survol(); as s) {
        <div class="bulle" role="tooltip">
          <strong>{{ jours[s.jour - 1] }} {{ s.heure }} h – {{ s.heure + 1 }} h</strong><br />{{ valeur(s.jour, s.heure) }} diffusion(s)
        </div>
      }
      <div class="visually-hidden"><table>
        <caption>Diffusions par jour et par heure</caption>
        <tr><th>Jour</th>@for (h of heures; track h) { <th>{{ h }} h</th> }</tr>
        @for (j of jours; track j; let ji = $index) {
          <tr><th>{{ j }}</th>@for (h of heures; track h) { <td>{{ valeur(ji + 1, h) }}</td> }</tr>
        }
      </table></div>
    }
  `,
  styles: `
    :host { display: block; position: relative; }
    .grille { display: grid; grid-template-columns: 2.25rem repeat(24, 1fr); gap: 2px; align-items: center; }
    .case { aspect-ratio: 1; border-radius: 3px; min-height: 10px; }
    .axe-h { font-size: 10px; color: var(--lr-texte-2); text-align: left; }
    .axe-j { font-size: 11px; color: var(--lr-texte-2); }
    .pied { display: flex; justify-content: space-between; align-items: center; margin-top: .5rem; gap: 1rem; flex-wrap: wrap; }
    .echelle { display: inline-flex; align-items: center; gap: .35rem; }
    .degrade { display: inline-block; width: 4rem; height: .5rem; border-radius: 2px; background: linear-gradient(90deg, color-mix(in oklab, var(--lr-barre) 12%, var(--tblr-bg-surface)), var(--lr-barre)); }
    .bulle { position: absolute; right: 0; top: -.25rem; transform: translateY(-100%); background: #1d2430; color: #fff; font-size: 12px; padding: 6px 10px; border-radius: 6px; pointer-events: none; white-space: nowrap; z-index: 5; }
    .vide { color: var(--lr-texte-2); font-size: 13px; padding: 1rem 0; }
  `,
})
export class HeuresPointeComponent {
  readonly donnees = input<CaseHoraire[]>([]);
  readonly jours = JOURS;
  readonly heures = Array.from({ length: 24 }, (_, i) => i);
  readonly survol = signal<{ jour: number; heure: number } | null>(null);

  private readonly index = computed(() => new Map(this.donnees().map((c) => [c.jour * 100 + c.heure, c.diffusions])));
  readonly total = computed(() => this.donnees().reduce((s, c) => s + c.diffusions, 0));
  private readonly max = computed(() => Math.max(1, ...this.donnees().map((c) => c.diffusions)));
  readonly resume = computed(() => {
    const pic = [...this.donnees()].sort((a, b) => b.diffusions - a.diffusions)[0];
    if (!pic) return '';
    // Plage de 3 h la plus chargée, toutes journées confondues.
    const parHeure = this.heures.map((h) => this.donnees().filter((c) => c.heure === h).reduce((s, c) => s + c.diffusions, 0));
    let meilleure = 0;
    for (let h = 0; h < 24; h++) if (parHeure[h] + parHeure[(h + 1) % 24] + parHeure[(h + 2) % 24] > parHeure[meilleure] + parHeure[(meilleure + 1) % 24] + parHeure[(meilleure + 2) % 24]) meilleure = h;
    return `Pic : ${JOURS[pic.jour - 1].toLowerCase()} ${pic.heure} h (${pic.diffusions}) · plage la plus chargée : ${meilleure} h – ${(meilleure + 3) % 24} h`;
  });

  valeur(jour: number, heure: number): number {
    return this.index().get(jour * 100 + heure) ?? 0;
  }

  couleur(jour: number, heure: number): string {
    const v = this.valeur(jour, heure);
    if (v === 0) return 'var(--tblr-bg-surface-secondary, #f1f3f6)';
    // Racine carrée : les petites valeurs restent visibles à côté du pic.
    const pct = Math.round(15 + 85 * Math.sqrt(v / this.max()));
    return `color-mix(in oklab, var(--lr-barre) ${pct}%, var(--tblr-bg-surface))`;
  }
}
