import { Component, OnInit, inject, signal } from '@angular/core';
import { DatePipe, PercentPipe } from '@angular/common';
import { FormsModule } from '@angular/forms';
import { ApiService } from '../core/api.service';
import { debutJourLocal } from '../core/fuseau';
import { Diffusion, Lieu, Oeuvre, TYPES_LIEU } from '../core/models';
import { Page, PaginationComponent } from '../ui/pagination.component';
import { Toasts } from '../ui/toasts';

/** Journal des diffusions comptées (une ligne = un passage d'un titre dans un lieu). */
@Component({
  selector: 'lr-diffusions',
  standalone: true,
  imports: [DatePipe, PercentPipe, FormsModule, PaginationComponent],
  template: `
    <div class="page-header d-print-none">
      <div class="container-xl">
        <div class="row g-2 align-items-center">
          <div class="col">
            <div class="page-pretitle">Journal</div>
            <h2 class="page-title">Diffusions</h2>
          </div>
          <div class="col-auto ms-auto">
            <button class="btn" (click)="exporter()"><i class="ti ti-download icon"></i>Export CSV</button>
          </div>
        </div>
      </div>
    </div>

    <div class="page-body">
      <div class="container-xl">
        <div class="card">
          <div class="card-body border-bottom py-3">
            <div class="row g-2">
              <div class="col-6 col-md-2"><input type="date" class="form-control" [(ngModel)]="du" (change)="recharger()" aria-label="Du" title="Du" /></div>
              <div class="col-6 col-md-2"><input type="date" class="form-control" [(ngModel)]="au" (change)="recharger()" aria-label="Au" title="Au" /></div>
              <div class="col-md-4">
                <select class="form-select" [(ngModel)]="lieu" (ngModelChange)="recharger()" aria-label="Lieu">
                  <option [ngValue]="null">Tous les lieux</option>
                  @for (l of lieux(); track l.id) { <option [ngValue]="l.id">{{ l.nom }}</option> }
                </select>
              </div>
              <div class="col-md-4">
                <select class="form-select" [(ngModel)]="oeuvre" (ngModelChange)="recharger()" aria-label="Œuvre">
                  <option [ngValue]="null">Toutes les œuvres</option>
                  @for (o of oeuvres(); track o.id) { <option [ngValue]="o.id">{{ o.titre }} — {{ o.artiste }}</option> }
                </select>
              </div>
            </div>
          </div>
          @if (chargement()) { <div class="progress progress-sm lr-chargement"><div class="progress-bar progress-bar-indeterminate"></div></div> }
          <div class="table-responsive">
            <table class="table table-vcenter card-table">
              <thead>
                <tr><th>Date (heure de Libreville)</th><th>Œuvre</th><th>Lieu</th><th>Durée captée</th><th class="text-end">Détections</th><th>Confiance</th><th>Appareil</th></tr>
              </thead>
              <tbody>
                @for (d of diffusions(); track d.id) {
                  <tr>
                    <td>{{ d.debut | date: 'dd/MM/yyyy' }}<div class="text-secondary small">{{ d.debut | date: 'HH:mm:ss' }} → {{ d.fin | date: 'HH:mm:ss' }}</div></td>
                    <td><div class="fw-medium">{{ d.oeuvre.titre }}</div><div class="text-secondary small">{{ d.oeuvre.artiste }}{{ d.oeuvre.isrc ? ' · ' + d.oeuvre.isrc : '' }}</div></td>
                    <td>{{ d.lieu.nom }}<div class="text-secondary small">{{ type(d.lieu.type) }}{{ d.lieu.ville ? ' · ' + d.lieu.ville : '' }}</div></td>
                    <td class="text-secondary">{{ duree(d.dureeSecondes) }}</td>
                    <td class="text-end">
                      {{ d.nbDetections }}
                      @if (d.nbDetections < 2) { <span class="badge bg-secondary-lt ms-1" title="Non comptée dans les statistiques (une seule détection)">isolée</span> }
                    </td>
                    <td>
                      <div class="d-flex align-items-center gap-2">
                        <div class="progress progress-sm w-50"><div class="progress-bar" [class.bg-green]="d.scoreConfiance >= 0.8" [class.bg-yellow]="d.scoreConfiance < 0.8" [style.width.%]="d.scoreConfiance * 100"></div></div>
                        <span>{{ d.scoreConfiance | percent: '1.0-0' }}</span>
                      </div>
                      <div class="text-secondary small">score max {{ d.scoreMax }}</div>
                    </td>
                    <td class="text-secondary small">{{ d.appareil?.nom ?? d.appareil?.identifiant?.slice(0, 8) ?? '—' }}</td>
                  </tr>
                } @empty {
                  @if (!chargement()) {
                    <tr><td colspan="7"><div class="empty py-4"><div class="empty-icon"><i class="ti ti-playlist icon"></i></div><p class="empty-title">Aucune diffusion pour ces filtres</p></div></td></tr>
                  }
                }
              </tbody>
            </table>
          </div>
          <lr-pagination [total]="total()" [page]="page" [taille]="taille" [tailles]="[30, 100, 250]" (changement)="paginer($event)" />
        </div>
        <p class="text-secondary small mt-3">
          <i class="ti ti-info-circle me-1"></i>Une diffusion vue sur une seule fenêtre de 12 s (« isolée ») n'entre pas dans les statistiques ni les rapports : voir Réglages.
        </p>
      </div>
    </div>
  `,
})
export class DiffusionsComponent implements OnInit {
  private readonly api = inject(ApiService);
  private readonly toasts = inject(Toasts);
  readonly diffusions = signal<Diffusion[]>([]);
  readonly lieux = signal<Lieu[]>([]);
  readonly oeuvres = signal<Oeuvre[]>([]);
  readonly total = signal(0);
  readonly chargement = signal(false);
  du = '';
  au = '';
  lieu: number | null = null;
  oeuvre: number | null = null;
  page = 0;
  taille = 30;

  ngOnInit(): void {
    this.api.tout<Lieu>('lieux').then((l) => this.lieux.set(l)).catch(() => undefined);
    this.api.tout<Oeuvre>('oeuvres').then((o) => this.oeuvres.set(o)).catch(() => undefined);
    this.charger();
  }

  type(t: string): string {
    return TYPES_LIEU[t] ?? t;
  }

  duree(s: number): string {
    return `${Math.floor(s / 60)} min ${String(s % 60).padStart(2, '0')} s`;
  }

  recharger(): void {
    this.page = 0;
    this.charger();
  }

  paginer(p: Page): void {
    this.page = p.page;
    this.taille = p.taille;
    this.charger();
  }

  async charger(): Promise<void> {
    this.chargement.set(true);
    try {
      const p = await this.api.liste<Diffusion>('diffusions', {
        page: this.page + 1,
        itemsPerPage: this.taille,
        // Journées de Libreville, converties en instants UTC pour l'API.
        'debut[after]': this.du ? debutJourLocal(this.du) : '',
        'debut[strictly_before]': this.au ? debutJourLocal(this.au, 1) : '',
        lieu: this.lieu,
        oeuvre: this.oeuvre,
      });
      this.diffusions.set(p.items);
      this.total.set(p.total);
    } catch (e) {
      this.toasts.erreur(e);
    } finally {
      this.chargement.set(false);
    }
  }

  async exporter(): Promise<void> {
    try {
      await this.api.telecharger('/api/export/diffusions.csv', { du: this.du, au: this.au, lieu: this.lieu, oeuvre: this.oeuvre }, 'diffusions.csv');
    } catch (e) {
      this.toasts.erreur(e);
    }
  }
}
