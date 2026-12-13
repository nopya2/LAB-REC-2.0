import { Component, OnInit, computed, inject, signal } from '@angular/core';
import { DatePipe, DecimalPipe } from '@angular/common';
import { FormsModule } from '@angular/forms';
import { ActivatedRoute, RouterLink } from '@angular/router';
import { ApiService } from '../core/api.service';
import { jourLocal } from '../core/fuseau';
import { CouvertureLieu, TYPES_LIEU } from '../core/models';
import { Toasts } from '../ui/toasts';

/** Seuils de lecture du taux de couverture (statut toujours accompagné d'une icône et d'un libellé). */
const BON = 0.9;
const MOYEN = 0.6;

/**
 * Indicateur « heures couvertes / heures d'ouverture » : part des heures d'ouverture de chaque lieu
 * pendant lesquelles au moins un téléphone écoutait. Détail jour par jour en cliquant sur un lieu.
 */
@Component({
  selector: 'lr-couverture',
  standalone: true,
  imports: [FormsModule, DatePipe, DecimalPipe, RouterLink],
  template: `
    <div class="page-header d-print-none">
      <div class="container-xl">
        <div class="row g-2 align-items-center">
          <div class="col">
            <div class="page-pretitle">Terrain</div>
            <h2 class="page-title">Couverture d'écoute</h2>
          </div>
        </div>
      </div>
    </div>

    <div class="page-body">
      <div class="container-xl">
        <div class="card mb-3">
          <div class="card-body">
            <div class="row g-3 align-items-end">
              <div class="col-sm-6 col-md-3">
                <label class="form-label" for="c-du">Du</label>
                <input id="c-du" type="date" class="form-control" [(ngModel)]="du" (change)="charger()" />
              </div>
              <div class="col-sm-6 col-md-3">
                <label class="form-label" for="c-au">Au</label>
                <input id="c-au" type="date" class="form-control" [(ngModel)]="au" (change)="charger()" />
              </div>
              <div class="col-md-3">
                <label class="form-label" for="c-recherche">Lieu</label>
                <input id="c-recherche" type="search" class="form-control" placeholder="Rechercher…" [ngModel]="recherche()" (ngModelChange)="recherche.set($event)" />
              </div>
              <div class="col-md-3 d-flex gap-2">
                <button class="btn" (click)="rapide(7)">7 jours</button>
                <button class="btn" (click)="rapide(30)">30 jours</button>
              </div>
            </div>
          </div>
        </div>

        <div class="row row-cards mb-3">
          <div class="col-sm-6 col-lg-3"><div class="card card-sm"><div class="card-body">
            <div class="text-secondary small">Couverture globale</div>
            <div class="h1 m-0">{{ global() === null ? '—' : (global()! * 100 | number: '1.0-0') + ' %' }}</div>
            <div class="text-secondary small">des heures d'ouverture renseignées</div>
          </div></div></div>
          <div class="col-sm-6 col-lg-3"><div class="card card-sm"><div class="card-body">
            <div class="text-secondary small">Heures écoutées</div>
            <div class="h1 m-0">{{ heures(totalCouvertes()) }}</div>
            <div class="text-secondary small">dont {{ heures(totalHors()) }} hors horaires</div>
          </div></div></div>
          <div class="col-sm-6 col-lg-3"><div class="card card-sm"><div class="card-body">
            <div class="text-secondary small"><i class="ti ti-alert-triangle text-danger me-1"></i>Lieux sous {{ moyen * 100 }} %</div>
            <div class="h1 m-0">{{ nbFaibles() }}</div>
            <div class="text-secondary small">à équiper ou à vérifier</div>
          </div></div></div>
          <div class="col-sm-6 col-lg-3"><div class="card card-sm"><div class="card-body">
            <div class="text-secondary small"><i class="ti ti-clock-question me-1"></i>Horaires non renseignés</div>
            <div class="h1 m-0">{{ nbSansHoraires() }}</div>
            <div class="text-secondary small"><a routerLink="/lieux">Compléter dans Lieux</a></div>
          </div></div></div>
        </div>

        <div class="card">
          <div class="card-header">
            <p class="card-subtitle m-0">
              <i class="ti ti-info-circle me-1"></i>Une minute est couverte si un téléphone du lieu a envoyé un signal de vie ou une fenêtre
              d'écoute. Les minutes hors horaires indiquent des horaires à corriger ou un téléphone laissé en écoute.
            </p>
          </div>
          @if (chargement()) { <div class="progress progress-sm lr-chargement"><div class="progress-bar progress-bar-indeterminate"></div></div> }
          <div class="table-responsive">
            <table class="table table-vcenter card-table">
              <thead><tr><th>Lieu</th><th class="w-25">Couverture</th><th class="text-end">Ouverture</th><th class="text-end">Écouté (ouvert)</th><th class="text-end">Hors horaires</th><th></th></tr></thead>
              <tbody>
                @for (l of affiches(); track l.lieu.id) {
                  <tr>
                    <td>
                      <a class="fw-medium" [routerLink]="['/lieux', l.lieu.id]">{{ l.lieu.nom }}</a>
                      <div class="text-secondary small">{{ type(l.lieu.type) }}{{ l.lieu.ville ? ' · ' + l.lieu.ville : '' }}</div>
                    </td>
                    <td>
                      @if (l.taux !== null) {
                        <div class="d-flex align-items-center gap-2">
                          <span class="text-nowrap small" [class]="'text-' + statut(l.taux).couleur"><i class="ti me-1" [class]="statut(l.taux).icone"></i>{{ l.taux * 100 | number: '1.0-0' }} %</span>
                          <div class="progress progress-sm flex-fill" role="progressbar" [attr.aria-valuenow]="l.taux * 100" aria-valuemin="0" aria-valuemax="100" [attr.aria-label]="'Couverture ' + (l.taux * 100 | number: '1.0-0') + ' %, ' + statut(l.taux).libelle">
                            <div class="progress-bar" [class]="'bg-' + statut(l.taux).couleur" [style.width.%]="l.taux * 100"></div>
                          </div>
                        </div>
                        <div class="text-secondary small">{{ statut(l.taux).libelle }}</div>
                      } @else if (!l.horairesDefinis) {
                        <span class="text-secondary small"><i class="ti ti-clock-question me-1"></i>Horaires non renseignés</span>
                      } @else {
                        <span class="text-secondary small">Fermé sur la période</span>
                      }
                    </td>
                    <td class="text-end text-nowrap">{{ l.horairesDefinis ? heures(l.minutesOuverture) : '—' }}</td>
                    <td class="text-end text-nowrap">{{ l.horairesDefinis ? heures(l.minutesCouvertesOuverture) : heures(l.minutesCouvertes) }}</td>
                    <td class="text-end text-nowrap text-secondary">{{ l.minutesHorsHoraires === null ? '—' : heures(l.minutesHorsHoraires) }}</td>
                    <td class="actions">
                      <button class="btn btn-icon btn-ghost-secondary" (click)="detailler(l)" title="Détail jour par jour" aria-label="Détail jour par jour"><i class="ti ti-calendar-stats icon"></i></button>
                    </td>
                  </tr>
                  @if (detail()?.lieu?.id === l.lieu.id && detail()!.jours) {
                    <tr class="bg-body-tertiary">
                      <td colspan="6" class="p-0">
                        <table class="table table-sm mb-0">
                          <caption class="px-3 small">Détail de {{ l.lieu.nom }}</caption>
                          <thead><tr><th class="ps-4">Jour</th><th class="w-25">Couverture</th><th class="text-end">Ouverture</th><th class="text-end">Écouté (ouvert)</th><th class="text-end pe-4">Écouté au total</th></tr></thead>
                          <tbody>
                            @for (j of detail()!.jours!; track j.jour) {
                              <tr>
                                <td class="ps-4 text-nowrap">{{ j.jour | date: 'EEE dd/MM' }}</td>
                                <td>
                                  @if (j.minutesOuverture > 0) {
                                    <div class="progress progress-sm" role="progressbar" [attr.aria-valuenow]="taux(j.minutesCouvertesOuverture, j.minutesOuverture) * 100" aria-valuemin="0" aria-valuemax="100">
                                      <div class="progress-bar" [class]="'bg-' + statut(taux(j.minutesCouvertesOuverture, j.minutesOuverture)).couleur" [style.width.%]="taux(j.minutesCouvertesOuverture, j.minutesOuverture) * 100"></div>
                                    </div>
                                  } @else { <span class="text-secondary small">Fermé</span> }
                                </td>
                                <td class="text-end">{{ heures(j.minutesOuverture) }}</td>
                                <td class="text-end">{{ heures(j.minutesCouvertesOuverture) }}{{ j.minutesOuverture ? ' (' + (taux(j.minutesCouvertesOuverture, j.minutesOuverture) * 100 | number: '1.0-0') + ' %)' : '' }}</td>
                                <td class="text-end pe-4 text-secondary">{{ heures(j.minutesCouvertes) }}</td>
                              </tr>
                            }
                          </tbody>
                        </table>
                      </td>
                    </tr>
                  }
                } @empty {
                  @if (!chargement()) {
                    <tr><td colspan="6"><div class="empty py-4"><div class="empty-icon"><i class="ti ti-clock-off icon"></i></div><p class="empty-title">Aucun lieu</p></div></td></tr>
                  }
                }
              </tbody>
            </table>
          </div>
        </div>
      </div>
    </div>
  `,
})
export class CouvertureComponent implements OnInit {
  private readonly api = inject(ApiService);
  private readonly toasts = inject(Toasts);
  readonly moyen = MOYEN;
  du = jourLocal(new Date(Date.now() - 6 * 86_400_000));
  au = jourLocal();
  readonly lieux = signal<CouvertureLieu[]>([]);
  readonly detail = signal<CouvertureLieu | null>(null);
  readonly recherche = signal('');
  readonly chargement = signal(false);

  /** Les moins bien couverts d'abord, puis les lieux sans horaires. */
  readonly affiches = computed(() => {
    const q = this.recherche().trim().toLowerCase();
    return this.lieux()
      .filter((l) => !q || l.lieu.nom.toLowerCase().includes(q) || (l.lieu.ville ?? '').toLowerCase().includes(q))
      .sort((a, b) => (a.taux ?? 2) - (b.taux ?? 2) || a.lieu.nom.localeCompare(b.lieu.nom));
  });
  readonly totalOuverture = computed(() => this.lieux().reduce((s, l) => s + l.minutesOuverture, 0));
  readonly global = computed(() => (this.totalOuverture() > 0 ? this.lieux().reduce((s, l) => s + l.minutesCouvertesOuverture, 0) / this.totalOuverture() : null));
  readonly totalCouvertes = computed(() => this.lieux().reduce((s, l) => s + l.minutesCouvertes, 0));
  readonly totalHors = computed(() => this.lieux().reduce((s, l) => s + (l.minutesHorsHoraires ?? 0), 0));
  readonly nbFaibles = computed(() => this.lieux().filter((l) => l.taux !== null && l.taux < MOYEN).length);
  readonly nbSansHoraires = computed(() => this.lieux().filter((l) => !l.horairesDefinis).length);

  /** Lieu demandé par l'URL (?lieu=, depuis la carte du tableau de bord) : son détail s'ouvre après chargement. */
  private lieuDemande: number | null = Number(inject(ActivatedRoute).snapshot.queryParamMap.get('lieu')) || null;

  ngOnInit(): void {
    this.charger();
  }

  rapide(jours: number): void {
    this.du = jourLocal(new Date(Date.now() - (jours - 1) * 86_400_000));
    this.au = jourLocal();
    this.charger();
  }

  async charger(): Promise<void> {
    this.chargement.set(true);
    this.detail.set(null);
    try {
      this.lieux.set((await this.api.couverture(this.du, this.au)).lieux);
      const demande = this.lieux().find((l) => l.lieu.id === this.lieuDemande);
      this.lieuDemande = null;
      if (demande) {
        this.recherche.set(demande.lieu.nom);
        await this.detailler(demande);
      }
    } catch (e) {
      this.toasts.erreur(e);
    } finally {
      this.chargement.set(false);
    }
  }

  async detailler(l: CouvertureLieu): Promise<void> {
    if (this.detail()?.lieu.id === l.lieu.id) {
      this.detail.set(null);
      return;
    }
    try {
      this.detail.set((await this.api.couverture(this.du, this.au, l.lieu.id)).lieux[0] ?? null);
    } catch (e) {
      this.toasts.erreur(e);
    }
  }

  statut(t: number): { couleur: string; icone: string; libelle: string } {
    if (t >= BON) return { couleur: 'green', icone: 'ti-circle-check', libelle: 'Bien couvert' };
    if (t >= MOYEN) return { couleur: 'yellow', icone: 'ti-alert-circle', libelle: 'Couverture partielle' };
    return { couleur: 'red', icone: 'ti-alert-triangle', libelle: 'Couverture faible' };
  }

  taux(couvertes: number, ouverture: number): number {
    return ouverture > 0 ? couvertes / ouverture : 0;
  }

  heures(minutes: number): string {
    const h = Math.floor(minutes / 60);
    const m = minutes % 60;
    return h ? `${h} h ${String(m).padStart(2, '0')}` : `${m} min`;
  }

  type(t: string): string {
    return TYPES_LIEU[t] ?? t;
  }
}
