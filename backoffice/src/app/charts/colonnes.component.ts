import { AfterViewInit, Component, ElementRef, OnDestroy, computed, input, signal, viewChild } from '@angular/core';
import { DecimalPipe } from '@angular/common';

export interface Point {
  libelle: string;
  /** Libellé court pour l'axe. */
  court: string;
  valeur: number;
}

/**
 * Colonnes d'une série temporelle (diffusions par jour/semaine/mois). Axe Y unique,
 * grille discrète, colonnes séparées de 2 px, sommet arrondi de 4 px, info-bulle au
 * survol d'une zone plus large que la colonne.
 */
@Component({
  selector: 'lr-colonnes',
  standalone: true,
  imports: [DecimalPipe],
  template: `
    <div class="cadre" #cadre>
    @if (points().length === 0) {
      <div class="vide">Aucune diffusion sur la période.</div>
    } @else {
        <svg [attr.viewBox]="'0 0 ' + L() + ' ' + H" [attr.width]="L()" [attr.height]="H" class="svg" role="img" [attr.aria-label]="'Diffusions par période, maximum ' + max()">
          @for (g of graduations(); track g) {
            <line [attr.x1]="G" [attr.x2]="L()" [attr.y1]="y(g)" [attr.y2]="y(g)" class="grille" />
            <text [attr.x]="G - 6" [attr.y]="y(g) + 4" class="axe" text-anchor="end">{{ g | number: '1.0-0' }}</text>
          }
          @for (p of points(); track $index) {
            <path [attr.d]="colonne($index, p.valeur)" class="col" [class.actif]="survol() === $index" />
            <rect [attr.x]="x($index)" y="0" [attr.width]="pas()" [attr.height]="H - B" fill="transparent"
                  (mouseenter)="survol.set($index)" (mouseleave)="survol.set(null)" />
            @if (afficherEtiquette($index)) {
              <text [attr.x]="x($index) + pas() / 2" [attr.y]="H - B + 16" class="axe" text-anchor="middle">{{ p.court }}</text>
            }
          }
          <line [attr.x1]="G" [attr.x2]="L()" [attr.y1]="H - B" [attr.y2]="H - B" class="base" />
        </svg>
        @if (survol() !== null) {
          <div class="bulle" [style.left.px]="x(survol()!) + pas() / 2">
            <strong>{{ points()[survol()!].libelle }}</strong><br />{{ points()[survol()!].valeur | number: '1.0-0' }} diffusions
          </div>
        }
    }
    </div>
  `,
  styles: `
    .cadre { position: relative; width: 100%; }
    .svg { display: block; overflow: visible; }
    .grille { stroke: var(--lr-grille); stroke-width: 1; vector-effect: non-scaling-stroke; }
    .base { stroke: var(--lr-texte-2); stroke-width: 1; vector-effect: non-scaling-stroke; }
    .axe { fill: var(--lr-texte-2); font-size: 11px; }
    .col { fill: var(--lr-barre); }
    .col.actif { fill: var(--lr-barre-survol); }
    .bulle { position: absolute; top: 0; transform: translateX(-50%); background: #1d2430; color: #fff; font-size: 12px; padding: 6px 10px; border-radius: 6px; pointer-events: none; white-space: nowrap; }
  `,
})
export class ColonnesComponent implements AfterViewInit, OnDestroy {
  readonly points = input<Point[]>([]);
  readonly survol = signal<number | null>(null);
  private readonly cadre = viewChild<ElementRef<HTMLDivElement>>('cadre');
  private observateur?: ResizeObserver;

  /** Repère en pixels réels (pas de déformation du texte) : largeur mesurée, hauteur, marges. */
  readonly L = signal(800);
  readonly H = 240;
  readonly G = 44;
  readonly B = 24;

  readonly max = computed(() => {
    const m = Math.max(1, ...this.points().map((p) => p.valeur));
    const ordre = 10 ** Math.floor(Math.log10(m));
    return Math.ceil(m / ordre) * ordre;
  });
  readonly graduations = computed(() => [...new Set([0, 0.25, 0.5, 0.75, 1].map((f) => Math.round(this.max() * f)))]);
  readonly pas = computed(() => (this.L() - this.G) / Math.max(1, this.points().length));

  ngAfterViewInit(): void {
    this.observateur = new ResizeObserver(() => {
      const w = this.cadre()?.nativeElement.clientWidth;
      if (w) {
        this.L.set(w);
      }
    });
    const el = this.cadre()?.nativeElement;
    if (el) {
      this.observateur.observe(el);
    }
  }

  ngOnDestroy(): void {
    this.observateur?.disconnect();
  }

  x(i: number): number {
    return this.G + i * this.pas();
  }

  y(v: number): number {
    return this.H - this.B - (v / this.max()) * (this.H - this.B - 8);
  }

  /** Colonne ancrée sur la ligne de base, sommet arrondi (rayon 4), 2 px d'écart. */
  colonne(i: number, v: number): string {
    const ecart = 2;
    const w = Math.max(1, this.pas() - ecart);
    const x0 = this.x(i) + ecart / 2;
    const base = this.H - this.B;
    const haut = this.y(v);
    if (v <= 0) {
      return '';
    }
    const r = Math.min(4, w / 2, base - haut);
    return `M${x0},${base} V${haut + r} Q${x0},${haut} ${x0 + r},${haut} H${x0 + w - r} Q${x0 + w},${haut} ${x0 + w},${haut + r} V${base} Z`;
  }

  afficherEtiquette(i: number): boolean {
    const n = this.points().length;
    const tous = Math.max(1, Math.ceil(n / Math.max(2, Math.floor(this.L() / 70))));
    return i % tous === 0;
  }
}
