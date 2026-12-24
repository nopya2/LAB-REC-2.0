import { Component, computed, input, output } from '@angular/core';
import { DecimalPipe } from '@angular/common';
import { FormsModule } from '@angular/forms';
import { ChoixRechercheComponent, Option } from './choix-recherche.component';

export interface Page {
  page: number;
  taille: number;
}

/** Pied de tableau Tabler : « 1 à 20 sur 143 », pages, nombre de lignes par page. */
@Component({
  selector: 'lr-pagination',
  standalone: true,
  imports: [DecimalPipe, FormsModule, ChoixRechercheComponent],
  template: `
    <div class="card-footer d-flex align-items-center flex-wrap gap-2">
      <p class="m-0 text-secondary">
        @if (total() > 0) {
          <span>{{ premier() | number }}</span> à <span>{{ dernier() | number }}</span> sur <span>{{ total() | number }}</span>
        } @else { Aucun résultat }
      </p>
      <div class="ms-auto d-flex align-items-center gap-3">
        <lr-choix-recherche taille="sm" style="width: 8.5rem" ariaLabel="Lignes par page" [options]="optionsTailles()" [vide]="false" [ngModel]="taille()" (ngModelChange)="changerTaille($event)" />
        <ul class="pagination m-0">
          <li class="page-item" [class.disabled]="page() === 0">
            <button class="page-link" (click)="aller(page() - 1)" aria-label="Page précédente"><i class="ti ti-chevron-left"></i></button>
          </li>
          @for (p of pages(); track $index) {
            @if (p === -1) {
              <li class="page-item disabled"><span class="page-link">…</span></li>
            } @else {
              <li class="page-item" [class.active]="p === page()"><button class="page-link" (click)="aller(p)">{{ p + 1 }}</button></li>
            }
          }
          <li class="page-item" [class.disabled]="page() >= nbPages() - 1">
            <button class="page-link" (click)="aller(page() + 1)" aria-label="Page suivante"><i class="ti ti-chevron-right"></i></button>
          </li>
        </ul>
      </div>
    </div>
  `,
  host: { class: 'd-contents' },
})
export class PaginationComponent {
  readonly total = input(0);
  readonly page = input(0);
  readonly taille = input(20);
  readonly tailles = input([20, 50, 100]);
  readonly changement = output<Page>();
  /** Tailles proposées, plus la taille actuelle si la page en utilise une autre (ex. 30). */
  readonly optionsTailles = computed<Option[]>(() =>
    [...new Set([...this.tailles(), this.taille()])].sort((a, b) => a - b).map((t) => ({ id: t, libelle: `${t} par page` })),
  );

  readonly nbPages = computed(() => Math.max(1, Math.ceil(this.total() / this.taille())));
  readonly premier = computed(() => Math.min(this.total(), this.page() * this.taille() + 1));
  readonly dernier = computed(() => Math.min(this.total(), (this.page() + 1) * this.taille()));

  /** Pages à afficher : la première, la dernière et 2 autour de la page courante (-1 = « … »). */
  readonly pages = computed(() => {
    const n = this.nbPages();
    const p = this.page();
    const res: number[] = [];
    for (let i = 0; i < n; i++) {
      if (i === 0 || i === n - 1 || Math.abs(i - p) <= 2) {
        res.push(i);
      } else if (res[res.length - 1] !== -1) {
        res.push(-1);
      }
    }
    return res;
  });

  aller(p: number): void {
    if (p >= 0 && p < this.nbPages() && p !== this.page()) {
      this.changement.emit({ page: p, taille: this.taille() });
    }
  }

  changerTaille(t: number): void {
    this.changement.emit({ page: 0, taille: Number(t) });
  }
}
