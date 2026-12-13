import { Component, OnInit, computed, inject, signal } from '@angular/core';
import { DecimalPipe } from '@angular/common';
import { FormsModule } from '@angular/forms';
import { ActivatedRoute, Router, RouterLink } from '@angular/router';
import { ApiService } from '../core/api.service';
import { AuthService } from '../core/auth.service';
import { messageErreur } from '../core/auth.interceptor';
import { AyantDroit, ClesOeuvre, Oeuvre, ROLES_AYANT_DROIT, RoleAyantDroit } from '../core/models';
import { Toasts } from '../ui/toasts';
import { ChoixRechercheComponent, optionsAyants } from '../ui/choix-recherche.component';

interface LigneCle {
  ayantDroit: number | null;
  role: RoleAyantDroit;
  part: number | null;
}

/** Clés de répartition par œuvre : qui touche quelle part (total = 100 %). Liste des œuvres à gauche, éditeur à droite. */
@Component({
  selector: 'lr-cles',
  standalone: true,
  imports: [FormsModule, DecimalPipe, RouterLink, ChoixRechercheComponent],
  template: `
    <div class="page-header d-print-none">
      <div class="container-xl">
        <div class="row g-2 align-items-center">
          <div class="col">
            <div class="page-pretitle">Catalogue</div>
            <h2 class="page-title">Clés de répartition</h2>
          </div>
          <div class="col-auto ms-auto"><a routerLink="/ayants-droit" class="btn"><i class="ti ti-id-badge-2 icon"></i>Ayants droit</a></div>
        </div>
      </div>
    </div>
    <div class="page-body">
      <div class="container-xl">
        <div class="row g-3">
          <div class="col-lg-4">
            <div class="card">
              <div class="card-body border-bottom py-3">
                <div class="input-icon mb-2">
                  <span class="input-icon-addon"><i class="ti ti-search icon"></i></span>
                  <input class="form-control" placeholder="Titre ou artiste…" [(ngModel)]="recherche" aria-label="Rechercher une œuvre" />
                </div>
                <label class="form-check form-switch m-0">
                  <input class="form-check-input" type="checkbox" [(ngModel)]="incompletesSeules" />
                  <span class="form-check-label">Clés incomplètes seulement ({{ nbIncompletes() }})</span>
                </label>
              </div>
              <div class="list-group list-group-flush overflow-auto lr-liste-oeuvres">
                @for (o of oeuvresFiltrees(); track o.id) {
                  <a href="#" class="list-group-item list-group-item-action" [class.active]="o.id === selection()?.oeuvre?.id" (click)="$event.preventDefault(); choisir(o.id)">
                    <div class="d-flex align-items-center">
                      <div class="text-truncate">
                        <div class="fw-medium text-truncate">{{ o.titre }}</div>
                        <div class="text-secondary small text-truncate">{{ o.artiste }}</div>
                      </div>
                      @if (o.clesCompletes) {
                        <span class="badge bg-green-lt ms-auto" title="Clés complètes (100 %)"><i class="ti ti-check"></i></span>
                      } @else {
                        <span class="badge bg-orange-lt ms-auto" title="Clés incomplètes : la part de l'œuvre reste au compte d'attente">{{ totalOeuvre(o) | number: '1.0-2' }} %</span>
                      }
                    </div>
                  </a>
                } @empty {
                  <div class="empty py-4"><p class="empty-title">Aucune œuvre</p></div>
                }
              </div>
            </div>
          </div>

          <div class="col-lg-8">
            @if (selection(); as s) {
              <div class="card">
                <div class="card-header">
                  <div>
                    <h3 class="card-title">{{ s.oeuvre.titre }}</h3>
                    <div class="text-secondary small">{{ s.oeuvre.artiste }}{{ s.oeuvre.isrc ? ' · ISRC ' + s.oeuvre.isrc : '' }}</div>
                  </div>
                  <div class="card-actions">
                    @if (total() === 100) {
                      <span class="badge bg-green-lt fs-5"><i class="ti ti-check me-1"></i>100 %</span>
                    } @else {
                      <span class="badge bg-orange-lt fs-5">{{ total() | number: '1.0-2' }} %</span>
                    }
                  </div>
                </div>
                <div class="card-body">
                  <div class="progress progress-separated mb-3" style="height: .6rem" aria-hidden="true">
                    @for (l of lignes(); track $index) {
                      <div class="progress-bar" [style.width.%]="l.part ?? 0" [style.background]="couleur($index)"></div>
                    }
                  </div>
                  <div class="table-responsive">
                    <table class="table table-vcenter">
                      <thead><tr><th>Ayant droit</th><th style="width: 11rem">Rôle</th><th style="width: 9rem" class="text-end">Part</th>@if (auth.estAdmin()) {<th style="width: 3rem"></th>}</tr></thead>
                      <tbody>
                        @for (l of lignes(); track $index; let i = $index) {
                          <tr>
                            <td>
                              @if (auth.estAdmin()) {
                                <div class="d-flex align-items-center gap-2">
                                  <span class="lr-pastille-cle" [style.background]="couleur(i)"></span>
                                  <lr-choix-recherche class="flex-fill" style="min-width: 0" [options]="optionsAyants()" [vide]="false" tous="Choisir un ayant droit…" placeholder="Nom ou code IPI…" [(ngModel)]="l.ayantDroit" (ngModelChange)="modifie.set(true)" [ariaLabel]="'Ayant droit, ligne ' + (i + 1)" />
                                </div>
                              } @else {
                                <span class="lr-pastille-cle me-2" [style.background]="couleur(i)"></span>{{ nomAyant(l.ayantDroit) }}
                              }
                            </td>
                            <td>
                              @if (auth.estAdmin()) {
                                <select class="form-select" [(ngModel)]="l.role" (ngModelChange)="modifie.set(true)" aria-label="Rôle">
                                  @for (r of roles; track r[0]) { <option [ngValue]="r[0]">{{ r[1] }}</option> }
                                </select>
                              } @else { {{ libelleRole(l.role) }} }
                            </td>
                            <td class="text-end">
                              @if (auth.estAdmin()) {
                                <div class="input-group">
                                  <input type="number" min="0.01" max="100" step="0.01" class="form-control text-end" [(ngModel)]="l.part" (ngModelChange)="modifie.set(true); recalculer()" aria-label="Part en %" />
                                  <span class="input-group-text">%</span>
                                </div>
                              } @else { {{ l.part | number: '1.0-2' }} % }
                            </td>
                            @if (auth.estAdmin()) {
                              <td><button class="btn btn-icon btn-ghost-danger" (click)="retirer(i)" title="Retirer" aria-label="Retirer"><i class="ti ti-trash icon"></i></button></td>
                            }
                          </tr>
                        } @empty {
                          <tr><td colspan="4" class="text-secondary">Aucune clé : la part de cette œuvre reste au compte d'attente lors des répartitions.</td></tr>
                        }
                      </tbody>
                    </table>
                  </div>
                  @if (auth.estAdmin()) {
                    <div class="d-flex flex-wrap gap-2 mt-2">
                      <button class="btn btn-sm" (click)="ajouter()"><i class="ti ti-plus icon"></i>Ajouter une ligne</button>
                      @if (lignes().length > 0 && total() !== 100) {
                        <button class="btn btn-sm btn-ghost-primary" (click)="equilibrer()" title="Ajuste la dernière ligne pour atteindre 100 %"><i class="ti ti-scale icon"></i>Compléter à 100 %</button>
                      }
                    </div>
                  }
                  @if (erreur()) { <div class="alert alert-danger mt-3 mb-0">{{ erreur() }}</div> }
                  @if (total() !== 100 && lignes().length > 0) {
                    <div class="alert alert-warning mt-3 mb-0"><i class="ti ti-alert-triangle me-1"></i>Le total doit faire exactement 100 % pour enregistrer. Tant que les clés sont incomplètes, la part de l'œuvre est mise au compte d'attente, puis reversée automatiquement une fois les clés complétées.</div>
                  }
                </div>
                @if (auth.estAdmin()) {
                  <div class="card-footer d-flex">
                    <button class="btn" (click)="choisir(s.oeuvre.id)" [disabled]="!modifie()">Annuler les modifications</button>
                    <button class="btn btn-primary ms-auto" (click)="enregistrer()" [disabled]="!modifie() || enCours() || (lignes().length > 0 && total() !== 100)">
                      @if (enCours()) { <span class="spinner-border spinner-border-sm me-2"></span> }Enregistrer les clés
                    </button>
                  </div>
                }
              </div>
            } @else {
              <div class="card"><div class="card-body"><div class="empty py-5"><div class="empty-icon"><i class="ti ti-chart-pie icon"></i></div><p class="empty-title">Choisissez une œuvre</p><p class="empty-subtitle text-secondary">Ses ayants droit et leurs parts s'afficheront ici.</p></div></div></div>
            }
          </div>
        </div>
      </div>
    </div>
  `,
  styles: `
    .lr-liste-oeuvres { max-height: calc(100vh - 20rem); }
    .lr-pastille-cle { display: inline-block; width: .65rem; height: .65rem; border-radius: 50%; flex: none; }
  `,
})
export class ClesComponent implements OnInit {
  private readonly api = inject(ApiService);
  private readonly toasts = inject(Toasts);
  private readonly route = inject(ActivatedRoute);
  private readonly router = inject(Router);
  readonly auth = inject(AuthService);
  readonly roles = Object.entries(ROLES_AYANT_DROIT) as [RoleAyantDroit, string][];

  readonly oeuvres = signal<Oeuvre[]>([]);
  readonly ayants = signal<AyantDroit[]>([]);
  readonly optionsAyants = computed(() => optionsAyants(this.ayants()));
  readonly selection = signal<ClesOeuvre | null>(null);
  readonly lignes = signal<LigneCle[]>([]);
  readonly total = signal(0);
  readonly modifie = signal(false);
  readonly enCours = signal(false);
  readonly erreur = signal<string | null>(null);
  recherche = '';
  incompletesSeules = false;


  readonly nbIncompletes = computed(() => this.oeuvres().filter((o) => !o.clesCompletes).length);

  oeuvresFiltrees(): Oeuvre[] {
    const q = this.recherche.trim().toLowerCase();
    return this.oeuvres().filter((o) => (!this.incompletesSeules || !o.clesCompletes) && (!q || `${o.titre} ${o.artiste}`.toLowerCase().includes(q)));
  }

  async ngOnInit(): Promise<void> {
    try {
      const [oeuvres, ayants] = await Promise.all([this.api.tout<Oeuvre>('oeuvres', { 'order[titre]': 'asc' }), this.api.tout<AyantDroit>('ayants_droit', { actif: true })]);
      this.oeuvres.set(oeuvres);
      this.ayants.set(ayants);
      const id = Number(this.route.snapshot.queryParamMap.get('oeuvre')) || oeuvres.find((o) => !o.clesCompletes)?.id || oeuvres[0]?.id;
      if (id) this.choisir(id);
    } catch (e) {
      this.toasts.erreur(e);
    }
  }

  /** Teintes catégorielles de la charte dans l'ordre fixe (jamais recyclées) ; au-delà de 6 lignes : gris. */
  couleur(i: number): string {
    return i < 6 ? `var(--lr-cat-${i + 1})` : 'var(--lr-texte-2)';
  }

  totalOeuvre(o: Oeuvre): number {
    return o.ayantsDroit.reduce((s, a) => s + a.part, 0);
  }

  libelleRole(r: RoleAyantDroit): string {
    return ROLES_AYANT_DROIT[r] ?? r;
  }

  nomAyant(id: number | null): string {
    return this.ayants().find((a) => a.id === id)?.nom ?? this.selection()?.cles.find((c) => c.ayantDroit.id === id)?.ayantDroit.nom ?? '—';
  }

  async choisir(id: number): Promise<void> {
    this.erreur.set(null);
    try {
      const s = await this.api.get<ClesOeuvre>(`oeuvres/${id}/cles`);
      this.selection.set(s);
      this.lignes.set(s.cles.map((c) => ({ ayantDroit: c.ayantDroit.id, role: c.role, part: c.part })));
      this.recalculer();
      this.modifie.set(false);
      this.router.navigate([], { queryParams: { oeuvre: id }, replaceUrl: true });
    } catch (e) {
      this.toasts.erreur(e);
    }
  }

  recalculer(): void {
    this.total.set(Math.round(this.lignes().reduce((s, l) => s + (Number(l.part) || 0), 0) * 100) / 100);
  }

  ajouter(): void {
    const reste = Math.max(0, Math.round((100 - this.total()) * 100) / 100);
    this.lignes.update((l) => [...l, { ayantDroit: null, role: 'auteur', part: reste || null }]);
    this.modifie.set(true);
    this.recalculer();
  }

  retirer(i: number): void {
    this.lignes.update((l) => l.filter((_, j) => j !== i));
    this.modifie.set(true);
    this.recalculer();
  }

  equilibrer(): void {
    const l = this.lignes();
    const autres = l.slice(0, -1).reduce((s, x) => s + (Number(x.part) || 0), 0);
    const derniere = Math.round((100 - autres) * 100) / 100;
    if (derniere > 0) {
      l[l.length - 1].part = derniere;
      this.lignes.set([...l]);
      this.modifie.set(true);
      this.recalculer();
    }
  }

  async enregistrer(): Promise<void> {
    const s = this.selection();
    if (!s) return;
    if (this.lignes().some((l) => l.ayantDroit === null || !l.part)) {
      this.erreur.set('Chaque ligne doit avoir un ayant droit et une part.');
      return;
    }
    this.enCours.set(true);
    this.erreur.set(null);
    try {
      const r = await this.api.put<ClesOeuvre>(`oeuvres/${s.oeuvre.id}/cles`, { cles: this.lignes() });
      this.selection.set(r);
      this.modifie.set(false);
      this.oeuvres.update((liste) => liste.map((o) => (o.id === r.oeuvre.id ? { ...o, clesCompletes: r.complet, ayantsDroit: r.cles.map((c) => ({ id: c.ayantDroit.id, nom: c.ayantDroit.nom, role: c.role, part: c.part })) } : o)));
      this.toasts.succes('Clés de répartition enregistrées.');
    } catch (e) {
      this.erreur.set(messageErreur(e));
    } finally {
      this.enCours.set(false);
    }
  }
}
