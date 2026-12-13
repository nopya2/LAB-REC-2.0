import { Component, OnDestroy, OnInit, inject, signal } from '@angular/core';
import { DecimalPipe } from '@angular/common';
import { FormsModule } from '@angular/forms';
import { ApiService } from '../core/api.service';
import { AuthService } from '../core/auth.service';
import { RouterLink } from '@angular/router';
import { ORIGINES, Oeuvre, Origine, ROLES_AYANT_DROIT } from '../core/models';
import { Referentiels } from '../core/referentiels.service';
import { STATUTS_INDEXATION } from '../core/format';
import { Dialogue } from '../ui/dialogue';
import { Page, PaginationComponent } from '../ui/pagination.component';
import { Toasts } from '../ui/toasts';
import { OeuvreDialogComponent } from './oeuvre-dialog.component';

const STATUTS = STATUTS_INDEXATION;

@Component({
  selector: 'lr-catalogue',
  standalone: true,
  imports: [DecimalPipe, FormsModule, PaginationComponent, RouterLink],
  template: `
    <div class="page-header d-print-none">
      <div class="container-xl">
        <div class="row g-2 align-items-center">
          <div class="col">
            <div class="page-pretitle">Œuvres et empreintes</div>
            <h2 class="page-title">Catalogue</h2>
          </div>
          @if (auth.estAdmin()) {
            <div class="col-auto ms-auto">
              <button class="btn btn-primary" (click)="ouvrir(null)"><i class="ti ti-plus icon"></i>Nouvelle œuvre</button>
            </div>
          }
        </div>
      </div>
    </div>

    <div class="page-body">
      <div class="container-xl">
        <div class="card">
          <div class="card-body border-bottom py-3">
            <div class="row g-2">
              <div class="col-md-3">
                <div class="input-icon">
                  <span class="input-icon-addon"><i class="ti ti-search icon"></i></span>
                  <input class="form-control" placeholder="Titre…" [(ngModel)]="titre" (input)="rechercher()" aria-label="Rechercher un titre" />
                </div>
              </div>
              <div class="col-md-3">
                <input class="form-control" placeholder="Artiste…" [(ngModel)]="artiste" (input)="rechercher()" aria-label="Rechercher un artiste" />
              </div>
              <div class="col-6 col-md-2">
                <select class="form-select" [(ngModel)]="origine" (ngModelChange)="page = 0; charger()" aria-label="Origine">
                  <option [ngValue]="null">Toutes origines</option>
                  @for (o of origines; track o[0]) { <option [ngValue]="o[0]">{{ o[1] }}</option> }
                </select>
              </div>
              <div class="col-6 col-md-2">
                <select class="form-select" [(ngModel)]="genre" (ngModelChange)="page = 0; charger()" aria-label="Genre">
                  <option [ngValue]="null">Tous les genres</option>
                  @for (g of referentiels.options('genre_musical'); track g.code) { <option [ngValue]="g.code">{{ g.libelle }}</option> }
                </select>
              </div>
              <div class="col-md-2">
                <select class="form-select" [(ngModel)]="statut" (ngModelChange)="page = 0; charger()" aria-label="Statut d'indexation">
                  <option [ngValue]="null">Toutes les indexations</option>
                  @for (s of statuts; track s[0]) { <option [ngValue]="s[0]">{{ s[1].libelle }}</option> }
                </select>
              </div>
            </div>
          </div>
          @if (chargement()) { <div class="progress progress-sm lr-chargement"><div class="progress-bar progress-bar-indeterminate"></div></div> }
          <div class="table-responsive">
            <table class="table table-vcenter card-table">
              <thead>
                <tr><th>Titre / artiste</th><th>ISRC</th><th>Ayants droit</th><th>Durée</th><th>Indexation</th><th></th></tr>
              </thead>
              <tbody>
                @for (o of oeuvres(); track o.id) {
                  <tr>
                    <td>
                      <a class="fw-medium" [routerLink]="['/oeuvres', o.id]">{{ o.titre }}</a>
                      <div class="text-secondary small">{{ o.artiste }}{{ o.album ? ' · ' + o.album : '' }}</div>
                      @if (o.origine || o.genre) {
                        <div class="mt-1">
                          @if (o.origine) { <span class="badge me-1" [class]="o.origine === 'national' ? 'bg-blue-lt' : 'bg-secondary-lt'">{{ origineLibelle(o.origine) }}</span> }
                          @if (o.genre) { <span class="badge bg-secondary-lt">{{ referentiels.libelle('genre_musical', o.genre) }}</span> }
                        </div>
                      }
                    </td>
                    <td class="text-secondary">{{ o.isrc ?? '—' }}</td>
                    <td class="text-secondary small">
                      {{ ayants(o) }}
                      @if (!o.clesCompletes) {
                        <div><a [routerLink]="['/cles']" [queryParams]="{ oeuvre: o.id }" class="badge bg-orange-lt mt-1" title="Les sommes de cette œuvre restent sur le compte d'attente"><i class="ti ti-alert-triangle me-1"></i>Clés incomplètes</a></div>
                      }
                    </td>
                    <td class="text-secondary">{{ duree(o.dureeSecondes) }}</td>
                    <td>
                      <span class="badge {{ info(o).badge }}" [title]="o.messageIndexation ?? ''"><i class="ti {{ info(o).icone }} me-1"></i>{{ info(o).libelle }}</span>
                      @if (o.statutIndexation === 'indexee') { <div class="text-secondary small mt-1">{{ o.nbEmpreintes | number }} empreintes</div> }
                    </td>
                    <td class="actions">
                      @if (auth.estAdmin()) {
                        <div class="btn-list flex-nowrap justify-content-end">
                          <button class="btn btn-icon btn-ghost-secondary" (click)="ouvrir(o)" title="Modifier / déposer l'audio" aria-label="Modifier"><i class="ti ti-edit icon"></i></button>
                          <button class="btn btn-icon btn-ghost-secondary" (click)="reindexer(o)" [disabled]="!o.nomFichierOriginal" title="Recalculer les empreintes" aria-label="Recalculer les empreintes"><i class="ti ti-refresh icon"></i></button>
                          <button class="btn btn-icon btn-ghost-danger" (click)="supprimer(o)" title="Supprimer" aria-label="Supprimer"><i class="ti ti-trash icon"></i></button>
                        </div>
                      }
                    </td>
                  </tr>
                } @empty {
                  @if (!chargement()) {
                    <tr><td colspan="6">
                      <div class="empty py-4">
                        <div class="empty-icon"><i class="ti ti-music icon"></i></div>
                        <p class="empty-title">Aucune œuvre</p>
                        <p class="empty-subtitle text-secondary">Ajoutez-en une, ou lancez « bin/console app:demo:generer » pour un catalogue de démonstration.</p>
                      </div>
                    </td></tr>
                  }
                }
              </tbody>
            </table>
          </div>
          <lr-pagination [total]="total()" [page]="page" [taille]="taille" (changement)="paginer($event)" />
        </div>
      </div>
    </div>
  `,
})
export class CatalogueComponent implements OnInit, OnDestroy {
  private readonly api = inject(ApiService);
  private readonly dialogue = inject(Dialogue);
  private readonly toasts = inject(Toasts);
  readonly auth = inject(AuthService);

  readonly statuts = Object.entries(STATUTS);
  readonly oeuvres = signal<Oeuvre[]>([]);
  readonly total = signal(0);
  readonly chargement = signal(false);
  titre = '';
  artiste = '';
  statut: string | null = null;
  origine: Origine | null = null;
  genre: string | null = null;
  readonly origines = Object.entries(ORIGINES) as [Origine, string][];
  readonly referentiels = inject(Referentiels);
  page = 0;
  taille = 20;
  private minuteur?: ReturnType<typeof setTimeout>;
  private suivi?: ReturnType<typeof setInterval>;

  ngOnInit(): void {
    this.charger();
    void this.referentiels.charger();
    // Rafraîchit tant que des indexations sont en cours.
    this.suivi = setInterval(() => {
      if (this.oeuvres().some((o) => o.statutIndexation === 'en_attente' || o.statutIndexation === 'en_cours')) {
        this.charger(true);
      }
    }, 3000);
  }

  ngOnDestroy(): void {
    clearInterval(this.suivi);
    clearTimeout(this.minuteur);
  }

  info(o: Oeuvre) {
    return STATUTS[o.statutIndexation] ?? STATUTS.sans_audio;
  }

  origineLibelle(o: Origine): string {
    return ORIGINES[o];
  }

  ayants(o: Oeuvre): string {
    return o.ayantsDroit.map((a) => `${a.nom} (${ROLES_AYANT_DROIT[a.role] ?? a.role}, ${a.part} %)`).join(', ') || '—';
  }

  duree(s?: number | null): string {
    return s ? `${Math.floor(s / 60)}:${String(Math.round(s % 60)).padStart(2, '0')}` : '—';
  }

  rechercher(): void {
    clearTimeout(this.minuteur);
    this.minuteur = setTimeout(() => {
      this.page = 0;
      this.charger();
    }, 300);
  }

  paginer(p: Page): void {
    this.page = p.page;
    this.taille = p.taille;
    this.charger();
  }

  async charger(silencieux = false): Promise<void> {
    if (!silencieux) {
      this.chargement.set(true);
    }
    try {
      const p = await this.api.liste<Oeuvre>('oeuvres', {
        page: this.page + 1, itemsPerPage: this.taille, titre: this.titre, artiste: this.artiste, statutIndexation: this.statut, origine: this.origine, genre: this.genre,
      });
      this.oeuvres.set(p.items);
      this.total.set(p.total);
    } catch (e) {
      this.toasts.erreur(e);
    } finally {
      this.chargement.set(false);
    }
  }

  async ouvrir(o: Oeuvre | null): Promise<void> {
    if (await this.dialogue.ouvrir<boolean>(OeuvreDialogComponent, o, 'lg')) {
      this.charger();
    }
  }

  async reindexer(o: Oeuvre): Promise<void> {
    try {
      await this.api.reindexer(o.id);
      this.toasts.succes(`Recalcul des empreintes de « ${o.titre} » lancé.`);
      this.charger(true);
    } catch (e) {
      this.toasts.erreur(e);
    }
  }

  async supprimer(o: Oeuvre): Promise<void> {
    if (!(await this.dialogue.confirmer(`Supprimer « ${o.titre} » ?`, 'Ses empreintes et ses diffusions comptées seront supprimées. Cette action est irréversible.'))) {
      return;
    }
    try {
      await this.api.supprimer('oeuvres', o.id);
      this.toasts.succes(`« ${o.titre} » a été supprimée.`);
      this.charger();
    } catch (e) {
      this.toasts.erreur(e);
    }
  }
}
