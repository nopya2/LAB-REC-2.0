import { Component, OnInit, computed, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { ActivatedRoute } from '@angular/router';
import { Referentiels } from '../../core/referentiels.service';
import { ApiService } from '../../core/api.service';
import { messageErreur } from '../../core/auth.interceptor';
import { MODES_CALCUL, jour, montant } from '../../core/format';
import { jourLocal } from '../../core/fuseau';
import { Bareme, Lieu, ResultatSimulation, TYPES_LIEU } from '../../core/models';
import { Toasts } from '../../ui/toasts';
import { ChoixRechercheComponent, optionsLieux } from '../../ui/choix-recherche.component';

/**
 * Simulateur : lieu + date → barème applicable, période, montant et détail du calcul. Les caractéristiques du lieu
 * et le nombre de diffusions peuvent être remplacés pour tester une hypothèse (sans rien enregistrer).
 */
@Component({
  selector: 'lr-simulateur',
  standalone: true,
  imports: [FormsModule, ChoixRechercheComponent],
  template: `
    <div class="page-header d-print-none">
      <div class="container-xl">
        <div class="page-pretitle">Redevances</div>
        <h2 class="page-title">Simulateur</h2>
      </div>
    </div>
    <div class="page-body">
      <div class="container-xl">
        <div class="row g-3">
          <div class="col-lg-5">
            <div class="card">
              <div class="card-body">
                <div class="mb-3">
                  <label class="form-label required" for="s-lieu">Lieu</label>
                  <lr-choix-recherche inputId="s-lieu" [options]="optionsLieux()" [vide]="false" tous="Choisir un lieu…" placeholder="Nom, type ou ville…" [(ngModel)]="lieuId" (ngModelChange)="choisirLieu()" />
                </div>
                <div class="row g-3 mb-3">
                  <div class="col-sm-6">
                    <label class="form-label" for="s-date">Date dans la période</label>
                    <input id="s-date" type="date" class="form-control" [(ngModel)]="date" (change)="simuler()" />
                  </div>
                  <div class="col-sm-6">
                    <label class="form-label" for="s-version">Barème</label>
                    <select id="s-version" class="form-select" [(ngModel)]="versionId" (ngModelChange)="simuler()">
                      <option [ngValue]="null">Celui qui s'applique</option>
                      @for (b of baremes(); track b.id) {
                        <optgroup [label]="b.nom">
                          @for (v of b.versions; track v.id) { <option [ngValue]="v.id">v{{ v.numero }} — depuis le {{ j(v.validDu) }}</option> }
                        </optgroup>
                      }
                    </select>
                  </div>
                </div>

                @if (lieu(); as l) {
                  <div class="hr-text">Hypothèses <span class="text-secondary fw-normal">(facultatif)</span></div>
                  <div class="row g-2">
                    <div class="col-6">
                      <label class="form-label" for="s-surf">Surface (m²)</label>
                      <input id="s-surf" type="number" min="1" class="form-control" [(ngModel)]="h.surfaceM2" [placeholder]="l.surfaceM2 ?? 'non renseignée'" (change)="simuler()" />
                    </div>
                    <div class="col-6">
                      <label class="form-label" for="s-places">Places</label>
                      <input id="s-places" type="number" min="1" class="form-control" [(ngModel)]="h.nbPlaces" [placeholder]="l.nbPlaces ?? 'non renseigné'" (change)="simuler()" />
                    </div>
                    <div class="col-6">
                      <label class="form-label" for="s-cat">Catégorie</label>
                      <select id="s-cat" class="form-select" [(ngModel)]="h.categorie" (ngModelChange)="simuler()">
                        <option [ngValue]="undefined">Actuelle ({{ l.categorie ? referentiels.libelle('categorie_lieu', l.categorie) : '—' }})</option>
                        @for (c of referentiels.options('categorie_lieu'); track c.code) { <option [ngValue]="c.code">{{ c.libelle }}</option> }
                      </select>
                    </div>
                    <div class="col-6">
                      <label class="form-label" for="s-nb">Diffusions</label>
                      <input id="s-nb" type="number" min="0" class="form-control" [(ngModel)]="nbDiffusions" [placeholder]="(r()?.nbDiffusionsComptees ?? '') + ' comptées'" (change)="simuler()" />
                    </div>
                    @for (f of drapeaux; track f[0]) {
                      <div class="col-6">
                        <label class="form-check form-switch m-0">
                          <input class="form-check-input" type="checkbox" [ngModel]="valeurDrapeau(f[0])" (ngModelChange)="basculer(f[0], $event)" />
                          <span class="form-check-label">{{ f[1] }}@if (h[f[0]] !== undefined) { <span class="text-orange">*</span> }</span>
                        </label>
                      </div>
                    }
                  </div>
                  @if (hypothese()) {
                    <button class="btn btn-sm btn-ghost-secondary mt-3" (click)="reinitialiser()"><i class="ti ti-arrow-back-up icon"></i>Revenir aux caractéristiques du lieu</button>
                  }
                }
                @if (erreur()) { <div class="alert alert-warning mt-3 mb-0">{{ erreur() }}</div> }
              </div>
            </div>
          </div>

          <div class="col-lg-7">
            @if (r(); as res) {
              <div class="card">
                <div class="card-header">
                  <div>
                    <h3 class="card-title">{{ res.bareme.nom }} <span class="text-secondary">v{{ res.version.numero }}</span></h3>
                    <p class="card-subtitle">{{ modes[res.version.modeCalcul] }} · {{ res.periode.libelle }} (du {{ j(res.periode.debut) }} au {{ j(res.periode.fin) }})
                      @if (res.periodeEnCours) { · <span class="text-orange">période en cours : diffusions à ce jour</span> }</p>
                  </div>
                  @if (hypothese()) { <div class="card-actions"><span class="badge bg-orange-lt">Hypothèse</span></div> }
                </div>
                <div class="card-body">
                  <div class="display-6 fw-bold mb-1">{{ m(res.total, res.devise) }}</div>
                  <div class="text-secondary mb-3">
                    Base {{ m(res.base, res.devise) }}@if (res.coefficientPct !== 0) { · ajustements {{ res.coefficientPct > 0 ? '+' : '' }}{{ res.coefficientPct }} % } · {{ res.nbDiffusions }} diffusion(s)
                  </div>
                  @for (w of res.avertissements; track w) { <div class="alert alert-warning py-2">{{ w }}</div> }
                  <table class="table table-vcenter">
                    <thead><tr><th>Élément</th><th class="text-end">Montant</th></tr></thead>
                    <tbody>
                      @for (l of res.detail; track $index) {
                        <tr><td>{{ l.libelle }}<div class="text-secondary small">{{ l.detail }}</div></td><td class="text-end text-nowrap" [class.text-green]="l.montant < 0">{{ m(l.montant, res.devise) }}</td></tr>
                      }
                    </tbody>
                    <tfoot><tr class="fw-bold"><td>Total de la période</td><td class="text-end text-nowrap">{{ m(res.total, res.devise) }}</td></tr></tfoot>
                  </table>
                  <p class="text-secondary small mb-0">Les majorations et réductions s'additionnent et s'appliquent à la base ; chaque ligne est arrondie au centime, le total au franc.</p>
                </div>
              </div>
            } @else {
              <div class="card"><div class="card-body"><div class="empty py-5"><div class="empty-icon"><i class="ti ti-calculator icon"></i></div>
                <p class="empty-title">Choisissez un lieu</p><p class="empty-subtitle text-secondary">Le montant et le détail du calcul s'affichent ici.</p></div></div></div>
            }
          </div>
        </div>
      </div>
    </div>
  `,
})
export class SimulateurComponent implements OnInit {
  private readonly api = inject(ApiService);
  readonly referentiels = inject(Referentiels);
  private readonly toasts = inject(Toasts);
  private readonly route = inject(ActivatedRoute);
  readonly modes = MODES_CALCUL;
  readonly j = jour;
  readonly m = montant;
  readonly drapeaux: [Drapeau, string][] = [['musiqueLive', 'Musique live'], ['soirees', 'Soirées'], ['ouvertureNuit', 'Ouverture de nuit'], ['saisonnier', 'Saisonnier']];

  readonly lieux = signal<Lieu[]>([]);
  readonly optionsLieux = computed(() => optionsLieux(this.lieux()));
  readonly baremes = signal<Bareme[]>([]);
  readonly r = signal<ResultatSimulation | null>(null);
  readonly erreur = signal<string | null>(null);
  lieuId: number | null = null;
  versionId: number | null = null;
  date = jourLocal();
  nbDiffusions: number | null = null;
  h: Partial<Record<Drapeau | 'surfaceM2' | 'nbPlaces' | 'categorie', unknown>> = {};
  readonly lieu = computed(() => this.lieux().find((l) => l.id === this.lieuIdSignal()) ?? null);
  private readonly lieuIdSignal = signal<number | null>(null);

  async ngOnInit(): Promise<void> {
    void this.referentiels.charger();
    try {
      const [lieux, baremes] = await Promise.all([this.api.tout<Lieu>('lieux'), this.api.tout<Bareme>('baremes')]);
      this.lieux.set(lieux);
      this.baremes.set(baremes);
      const id = Number(this.route.snapshot.queryParamMap.get('lieu'));
      if (id) {
        this.lieuId = id;
        this.choisirLieu();
      }
    } catch (e) {
      this.toasts.erreur(e);
    }
  }

  type(t: string): string {
    return TYPES_LIEU[t] ?? t;
  }

  valeurDrapeau(f: Drapeau): boolean {
    return (this.h[f] as boolean | undefined) ?? !!this.lieu()?.[f];
  }

  basculer(f: Drapeau, v: boolean): void {
    this.h[f] = v === !!this.lieu()?.[f] ? undefined : v;
    this.simuler();
  }

  hypothese(): boolean {
    return Object.values(this.h).some((v) => v !== undefined && v !== null && v !== '') || (this.nbDiffusions !== null && (this.nbDiffusions as unknown) !== '');
  }

  reinitialiser(): void {
    this.h = {};
    this.nbDiffusions = null;
    this.simuler();
  }

  choisirLieu(): void {
    this.lieuIdSignal.set(this.lieuId);
    this.h = {};
    this.nbDiffusions = null;
    this.simuler();
  }

  async simuler(): Promise<void> {
    if (!this.lieuId) return;
    this.erreur.set(null);
    const caracteristiques = Object.fromEntries(Object.entries(this.h).filter(([, v]) => v !== undefined && v !== null && v !== ''));
    try {
      this.r.set(await this.api.post<ResultatSimulation>('redevances/simuler', {
        lieu: this.lieuId, date: this.date, version: this.versionId, nbDiffusions: this.nbDiffusions, caracteristiques,
      }));
    } catch (e) {
      this.r.set(null);
      this.erreur.set(messageErreur(e));
    }
  }
}

type Drapeau = 'musiqueLive' | 'soirees' | 'ouvertureNuit' | 'saisonnier';
