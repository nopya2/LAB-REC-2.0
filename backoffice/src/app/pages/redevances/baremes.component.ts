import { Component, OnInit, computed, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { RouterLink } from '@angular/router';
import { Referentiels } from '../../core/referentiels.service';
import { ApiService } from '../../core/api.service';
import { AuthService } from '../../core/auth.service';
import { messageErreur } from '../../core/auth.interceptor';
import { CRITERES, MODES_CALCUL, PERIODICITES, jour, montant } from '../../core/format';
import { jourLocal } from '../../core/fuseau';
import { Bareme, BaremeVersion, CoefficientBareme, ModeCalcul, Periodicite, ReferencesBaremes, TYPES_LIEU, TrancheBareme } from '../../core/models';
import { DONNEES_DIALOGUE, Dialogue, DialogueRef, EnteteDialogueComponent } from '../../ui/dialogue';
import { Toasts } from '../../ui/toasts';
import { ChargementComponent } from './commun';

const MOIS_PAR_PERIODE: Record<Periodicite, number> = { mensuelle: 1, trimestrielle: 3, annuelle: 12 };

/** « AAAA-MM-01 » de début de période contenant (ou suivant, si `apres`) la date donnée. */
function debutPeriode(p: Periodicite, date: string, apres = false): string {
  const [a, m] = date.split('-').map(Number);
  const pas = MOIS_PAR_PERIODE[p];
  let mois = Math.floor((m - 1) / pas) * pas + (apres ? pas : 0); // mois 0-indexé
  const annee = a + Math.floor(mois / 12);
  mois %= 12;
  return `${annee}-${String(mois + 1).padStart(2, '0')}-01`;
}

function estDebut(p: Periodicite, date: string): boolean {
  return debutPeriode(p, date) === date;
}

/** Premier début de période (nouvelle périodicité) postérieur à aujourd'hui et à la dernière version, qui clôt aussi proprement celle-ci. */
function prochainDebut(p: Periodicite, derniere?: BaremeVersion): string {
  const reference = derniere && derniere.validDu >= jourLocal() ? derniere.validDu : jourLocal();
  let d = debutPeriode(p, reference, true);
  for (let i = 0; derniere && !estDebut(derniere.periodicite, d) && i < 12; i++) d = debutPeriode(p, d, true);
  return d;
}

interface DonneesVersion {
  refs: ReferencesBaremes;
  bareme: Bareme | null; // null : nouveau barème
}

interface Brouillon {
  validDu: string;
  typesEtablissement: string[];
  modeCalcul: ModeCalcul;
  periodicite: Periodicite;
  devise: string;
  montantForfait: number | null;
  montantParDiffusion: number | null;
  forfaitMinimum: number | null;
  seuilDiffusions: number | null;
  commentaire: string;
  tranches: TrancheBareme[];
  coefficients: CoefficientBareme[];
}

/** Création d'un barème (avec sa v1) ou d'une nouvelle version, pré-remplie avec la dernière. */
@Component({
  selector: 'lr-version-dialog',
  standalone: true,
  imports: [FormsModule, EnteteDialogueComponent],
  template: `
    <lr-entete-dialogue [titre]="d.bareme ? 'Nouvelle version — ' + d.bareme.nom : 'Nouveau barème'" />
    <div class="modal-body">
      @if (!d.bareme) {
        <div class="row g-3 mb-3">
          <div class="col-sm-4"><label class="form-label required" for="b-code">Code</label><input id="b-code" class="form-control text-uppercase" [(ngModel)]="code" placeholder="DEBITS-BOISSONS" /></div>
          <div class="col-sm-8"><label class="form-label required" for="b-nom">Nom</label><input id="b-nom" class="form-control" [(ngModel)]="nom" /></div>
          <div class="col-12"><label class="form-label" for="b-desc">Description</label><textarea id="b-desc" class="form-control" rows="2" [(ngModel)]="description"></textarea></div>
        </div>
        <div class="hr-text">Première version</div>
      } @else if (derniere) {
        <div class="alert alert-info">
          Une version n'est jamais modifiée : celle-ci remplacera la v{{ derniere.numero }} à partir de la date choisie, qui sera close la veille.
          Les avis déjà calculés gardent leur version.
        </div>
      }

      <div class="row g-3">
        <div class="col-sm-4">
          <label class="form-label required" for="v-per">Périodicité</label>
          <select id="v-per" class="form-select" [(ngModel)]="v.periodicite" (ngModelChange)="periodiciteChangee()">
            @for (p of d.refs.periodicites; track p) { <option [value]="p">{{ periodicites[p] }}</option> }
          </select>
        </div>
        <div class="col-sm-4">
          <label class="form-label required" for="v-du">En vigueur à partir du</label>
          <input id="v-du" type="date" class="form-control" [class.is-invalid]="!debutValide()" [(ngModel)]="v.validDu" />
          @if (!debutValide()) { <div class="invalid-feedback">Premier jour d'une période {{ v.periodicite }}.</div> }
        </div>
        <div class="col-sm-4">
          <label class="form-label" for="v-dev">Devise</label>
          <input id="v-dev" class="form-control text-uppercase" maxlength="3" [(ngModel)]="v.devise" />
        </div>

        <div class="col-12">
          <div class="form-label required">Types d'établissement couverts</div>
          <div class="d-flex flex-wrap gap-3">
            @for (t of d.refs.typesEtablissement; track t) {
              <label class="form-check form-check-inline m-0">
                <input class="form-check-input" type="checkbox" [checked]="v.typesEtablissement.includes(t)" (change)="basculerType(t)" />
                <span class="form-check-label">{{ typesLieu[t] || t }}</span>
              </label>
            }
          </div>
          <div class="form-hint">Un type ne relève que d'un seul barème actif à une date donnée.</div>
        </div>

        <div class="col-12">
          <div class="form-label required">Mode de calcul</div>
          <div class="form-selectgroup">
            @for (m of d.refs.modesCalcul; track m) {
              <label class="form-selectgroup-item">
                <input type="radio" name="mode" class="form-selectgroup-input" [value]="m" [(ngModel)]="v.modeCalcul" />
                <span class="form-selectgroup-label">{{ modes[m] }}</span>
              </label>
            }
          </div>
        </div>

        @switch (v.modeCalcul) {
          @case ('forfait') {
            <div class="col-sm-6"><label class="form-label required" for="v-forf">Montant par période ({{ v.devise }})</label><input id="v-forf" type="number" min="0" class="form-control" [(ngModel)]="v.montantForfait" /></div>
          }
          @case ('diffusion') {
            <div class="col-sm-6"><label class="form-label required" for="v-pd">Montant par diffusion ({{ v.devise }})</label><input id="v-pd" type="number" min="0" step="0.01" class="form-control" [(ngModel)]="v.montantParDiffusion" /></div>
          }
          @case ('mixte') {
            <div class="col-sm-4"><label class="form-label required" for="v-min">Forfait minimum</label><input id="v-min" type="number" min="0" class="form-control" [(ngModel)]="v.forfaitMinimum" /></div>
            <div class="col-sm-4"><label class="form-label" for="v-seuil">Diffusions incluses</label><input id="v-seuil" type="number" min="0" class="form-control" [(ngModel)]="v.seuilDiffusions" placeholder="0" /></div>
            <div class="col-sm-4"><label class="form-label required" for="v-pd2">Par diffusion au-delà</label><input id="v-pd2" type="number" min="0" step="0.01" class="form-control" [(ngModel)]="v.montantParDiffusion" /></div>
          }
          @case ('criteres') {
            <div class="col-12">
              <div class="d-flex align-items-center mb-2">
                <div class="form-label m-0 required">Tranches</div>
                <button class="btn btn-sm btn-ghost-primary ms-auto" (click)="ajouterTranche()"><i class="ti ti-plus icon"></i>Tranche</button>
              </div>
              <div class="form-hint mb-2">Pour chaque critère, la première tranche qui correspond au lieu s'applique : son montant s'ajoute à la base, puis son coefficient multiplie la base.</div>
              <div class="table-responsive">
                <table class="table table-sm table-vcenter mb-0">
                  <thead><tr><th>Critère</th><th>Valeur ou bornes</th><th>Montant</th><th>Coef.</th><th></th></tr></thead>
                  <tbody>
                    @for (t of v.tranches; track $index; let i = $index) {
                      <tr>
                        <td style="min-width: 10rem">
                          <select class="form-select form-select-sm" [(ngModel)]="t.critere" [attr.aria-label]="'Critère tranche ' + (i + 1)">
                            @for (c of d.refs.criteres; track c) { <option [value]="c">{{ criteres[c] }}</option> }
                          </select>
                        </td>
                        <td style="min-width: 12rem">
                          @if (t.critere === 'surface_m2' || t.critere === 'nb_places') {
                            <div class="input-group input-group-sm">
                              <input type="number" class="form-control" placeholder="de" [(ngModel)]="t.borneMin" aria-label="Borne minimale" />
                              <input type="number" class="form-control" placeholder="à" [(ngModel)]="t.borneMax" aria-label="Borne maximale" />
                            </div>
                          } @else if (t.critere === 'categorie') {
                            <select class="form-select form-select-sm" [(ngModel)]="t.valeur" aria-label="Catégorie">
                              @for (c of d.refs.categories; track c.code) { <option [value]="c.code">{{ c.libelle }}</option> }
                              @if (t.valeur && !estCategorieActive(t.valeur)) { <option [value]="t.valeur">{{ referentiels.libelle('categorie_lieu', t.valeur) }} (désactivée)</option> }
                            </select>
                          } @else {
                            <input class="form-control form-control-sm" placeholder="Quartier ou ville" [(ngModel)]="t.valeur" aria-label="Zone" />
                          }
                        </td>
                        <td><input type="number" min="0" class="form-control form-control-sm" style="width: 7rem" [(ngModel)]="t.montant" aria-label="Montant" /></td>
                        <td><input type="number" min="0" step="0.05" class="form-control form-control-sm" style="width: 5rem" [(ngModel)]="t.coefficient" placeholder="×1" aria-label="Coefficient" /></td>
                        <td><button class="btn btn-sm btn-ghost-danger btn-icon" (click)="v.tranches.splice(i, 1)" aria-label="Retirer la tranche"><i class="ti ti-x icon"></i></button></td>
                      </tr>
                    } @empty { <tr><td colspan="5" class="text-secondary">Aucune tranche.</td></tr> }
                  </tbody>
                </table>
              </div>
            </div>
          }
        }

        <div class="col-12">
          <div class="d-flex align-items-center mb-2">
            <div class="form-label m-0">Majorations et réductions</div>
            <button class="btn btn-sm btn-ghost-primary ms-auto" (click)="ajouterCoefficient()"><i class="ti ti-plus icon"></i>Ajustement</button>
          </div>
          <div class="form-hint mb-2">Les taux s'additionnent et s'appliquent à la base (ex. +20 % et −10 % donnent +10 %) ; le montant ne descend jamais sous zéro.</div>
          @for (k of v.coefficients; track $index; let i = $index) {
            <div class="row g-2 mb-2 align-items-center">
              <div class="col-sm-3">
                <select class="form-select form-select-sm" [(ngModel)]="k.sens" aria-label="Sens">
                  <option value="majoration">Majoration</option><option value="reduction">Réduction</option>
                </select>
              </div>
              <div class="col-sm-3">
                <select class="form-select form-select-sm" [(ngModel)]="k.condition" aria-label="Condition">
                  @for (c of conditions; track c[0]) { <option [value]="c[0]">{{ c[1] }}</option> }
                </select>
              </div>
              <div class="col-sm-2"><div class="input-group input-group-sm"><input type="number" min="0" max="100" class="form-control" [(ngModel)]="k.tauxPct" aria-label="Taux" /><span class="input-group-text">%</span></div></div>
              <div class="col-sm-3">
                @if (k.condition === 'surface_max') {
                  <div class="input-group input-group-sm"><span class="input-group-text">≤</span><input type="number" min="1" class="form-control" [(ngModel)]="k.seuil" aria-label="Surface maximale" /><span class="input-group-text">m²</span></div>
                } @else {
                  <input class="form-control form-control-sm" placeholder="Libellé (facultatif)" [(ngModel)]="k.libelle" aria-label="Libellé" />
                }
              </div>
              <div class="col-sm-1 text-end"><button class="btn btn-sm btn-ghost-danger btn-icon" (click)="v.coefficients.splice(i, 1)" aria-label="Retirer l'ajustement"><i class="ti ti-x icon"></i></button></div>
            </div>
          } @empty { <div class="text-secondary small">Aucun ajustement.</div> }
        </div>

        <div class="col-12"><label class="form-label" for="v-com">Commentaire</label><textarea id="v-com" class="form-control" rows="3" [(ngModel)]="v.commentaire" placeholder="Motif du changement de tarif, référence de la décision…"></textarea></div>
      </div>
      @if (erreur()) { <div class="alert alert-danger mt-3 mb-0">{{ erreur() }}</div> }
    </div>
    <div class="modal-footer">
      <button class="btn me-auto" (click)="ref.fermer()">Annuler</button>
      <button class="btn btn-primary" [disabled]="enCours() || !debutValide() || (!d.bareme && (!code || !nom))" (click)="enregistrer()">
        {{ d.bareme ? 'Créer la version' : 'Créer le barème' }}
      </button>
    </div>
  `,
})
export class VersionDialogComponent {
  readonly ref = inject(DialogueRef<Bareme>);
  readonly d = inject(DONNEES_DIALOGUE) as DonneesVersion;
  private readonly api = inject(ApiService);
  readonly referentiels = inject(Referentiels);
  readonly modes = MODES_CALCUL;
  readonly periodicites = PERIODICITES;
  readonly criteres = CRITERES;
  readonly typesLieu = TYPES_LIEU;
  readonly conditions = Object.entries(this.d.refs.conditions);

  estCategorieActive(code: string): boolean {
    return this.d.refs.categories.some((c) => c.code === code);
  }
  readonly derniere = this.d.bareme?.versions.reduce<BaremeVersion | undefined>((a, x) => (!a || x.numero > a.numero ? x : a), undefined);
  readonly enCours = signal(false);
  readonly erreur = signal<string | null>(null);
  code = '';
  nom = '';
  description = '';
  v: Brouillon = this.depart();

  private depart(): Brouillon {
    const b = this.derniere;
    const periodicite = b?.periodicite ?? 'mensuelle';
    return {
      validDu: prochainDebut(periodicite, b),
      typesEtablissement: [...(b?.typesEtablissement ?? [])],
      modeCalcul: b?.modeCalcul ?? 'forfait',
      periodicite,
      devise: b?.devise ?? 'XAF',
      montantForfait: b?.montantForfait ?? null,
      montantParDiffusion: b?.montantParDiffusion ?? null,
      forfaitMinimum: b?.forfaitMinimum ?? null,
      seuilDiffusions: b?.seuilDiffusions ?? null,
      commentaire: '',
      tranches: (b?.tranches ?? []).map(({ id: _id, ...t }) => ({ ...t })),
      coefficients: (b?.coefficients ?? []).map(({ id: _id, ...k }) => ({ ...k })),
    };
  }

  debutValide(): boolean {
    return !!this.v.validDu && estDebut(this.v.periodicite, this.v.validDu);
  }

  periodiciteChangee(): void {
    if (!this.debutValide()) this.v.validDu = prochainDebut(this.v.periodicite, this.derniere);
  }

  basculerType(t: string): void {
    const l = this.v.typesEtablissement;
    this.v.typesEtablissement = l.includes(t) ? l.filter((x) => x !== t) : [...l, t];
  }

  ajouterTranche(): void {
    const precedente = this.v.tranches.at(-1);
    this.v.tranches.push({ critere: precedente?.critere ?? 'surface_m2', borneMin: precedente?.borneMax ?? null, borneMax: null, valeur: null, montant: null, coefficient: null });
  }

  ajouterCoefficient(): void {
    this.v.coefficients.push({ libelle: '', sens: 'majoration', tauxPct: 10, condition: 'musique_live', seuil: null });
  }

  async enregistrer(): Promise<void> {
    this.enCours.set(true);
    this.erreur.set(null);
    const version = { ...this.v, devise: this.v.devise.toUpperCase(), tranches: this.v.modeCalcul === 'criteres' ? this.v.tranches : [] };
    try {
      const b = this.d.bareme
        ? await this.api.post<Bareme>(`baremes/${this.d.bareme.id}/versions`, version)
        : await this.api.post<Bareme>('baremes', { code: this.code.trim().toUpperCase(), nom: this.nom.trim(), description: this.description.trim(), version });
      this.ref.fermer(b);
    } catch (e) {
      this.erreur.set(messageErreur(e));
    } finally {
      this.enCours.set(false);
    }
  }
}

/** Barèmes : liste, version en vigueur, historique des versions ; l'administrateur crée barèmes et versions. */
@Component({
  selector: 'lr-baremes',
  standalone: true,
  imports: [RouterLink, ChargementComponent],
  template: `
    <div class="page-header d-print-none">
      <div class="container-xl">
        <div class="row g-2 align-items-center">
          <div class="col">
            <div class="page-pretitle">Redevances</div>
            <h2 class="page-title">Barèmes</h2>
          </div>
          <div class="col-auto ms-auto btn-list">
            <a routerLink="/redevances/simulateur" class="btn"><i class="ti ti-calculator icon"></i>Simulateur</a>
            @if (auth.estAdmin()) { <button class="btn btn-primary" [disabled]="!refs()" (click)="nouveau()"><i class="ti ti-plus icon"></i>Nouveau barème</button> }
          </div>
        </div>
      </div>
    </div>
    <div class="page-body">
      <div class="container-xl">
        <div class="row g-3">
          <div class="col-lg-5">
            <div class="card">
              <lr-chargement [actif]="chargement()" />
              <div class="list-group list-group-flush">
                @for (b of baremes(); track b.id) {
                  <a href="#" class="list-group-item list-group-item-action" [class.active]="b.id === courantId()" (click)="$event.preventDefault(); courantId.set(b.id)">
                    <div class="d-flex align-items-start gap-2">
                      <div class="flex-fill">
                        <div class="fw-medium">{{ b.nom }} <span class="text-secondary small">{{ b.code }}</span></div>
                        @if (b.versionCourante; as v) {
                          <div class="small text-secondary">v{{ v.numero }} · {{ modes[v.modeCalcul] }} · {{ resume(v) }}</div>
                          <div class="mt-1">@for (t of v.typesEtablissement; track t) { <span class="badge bg-secondary-lt me-1">{{ typesLieu[t] || t }}</span> }</div>
                        } @else { <div class="small text-orange">Aucune version en vigueur aujourd'hui</div> }
                      </div>
                      @if (!b.actif) { <span class="badge bg-secondary-lt">Inactif</span> }
                    </div>
                  </a>
                } @empty {
                  <div class="empty py-4"><div class="empty-icon"><i class="ti ti-receipt-tax icon"></i></div><p class="empty-title">Aucun barème</p></div>
                }
              </div>
            </div>
          </div>

          <div class="col-lg-7">
            @if (courant(); as b) {
              <div class="card mb-3">
                <div class="card-header">
                  <div>
                    <h3 class="card-title">{{ b.nom }}</h3>
                    <p class="card-subtitle" style="white-space: pre-line">{{ b.description || 'Code ' + b.code }}</p>
                  </div>
                  @if (auth.estAdmin()) {
                    <div class="card-actions d-flex align-items-center gap-3 flex-shrink-0">
                      <label class="form-check form-switch m-0">
                        <input class="form-check-input" type="checkbox" [checked]="b.actif" (change)="basculerActif(b)" />
                        <span class="form-check-label">Actif</span>
                      </label>
                      <button class="btn btn-sm btn-primary" [disabled]="!refs()" (click)="nouvelleVersion(b)"><i class="ti ti-git-branch icon"></i>Nouvelle version</button>
                    </div>
                  }
                </div>
              </div>

              @for (v of b.versions; track v.id) {
                <div class="card mb-3" [class.card-active]="v.id === b.versionCourante?.id">
                  <div class="card-header">
                    <div>
                      <h4 class="card-title">
                        Version {{ v.numero }}
                        @if (v.id === b.versionCourante?.id) { <span class="badge bg-green-lt ms-2">En vigueur</span> }
                        @else if (v.validDu > aujourdhui) { <span class="badge bg-blue-lt ms-2">À venir</span> }
                      </h4>
                      <p class="card-subtitle">
                        Du {{ j(v.validDu) }} {{ v.validAu ? 'au ' + j(v.validAu) : '— sans fin' }} · {{ periodicites[v.periodicite] }}
                        @if (v.creePar) { · par {{ v.creePar }} }
                      </p>
                    </div>
                  </div>
                  <div class="card-body">
                    <div class="mb-2">@for (t of v.typesEtablissement; track t) { <span class="badge bg-secondary-lt me-1">{{ typesLieu[t] || t }}</span> }</div>
                    <div class="fw-medium">{{ modes[v.modeCalcul] }} — {{ resume(v) }}</div>
                    @if (v.tranches.length) {
                      <table class="table table-sm mt-2 mb-0">
                        <thead><tr><th>Critère</th><th>Tranche</th><th class="text-end">Montant</th><th class="text-end">Coef.</th></tr></thead>
                        <tbody>
                          @for (t of v.tranches; track $index) {
                            <tr><td>{{ criteres[t.critere] }}</td><td>{{ tranche(t) }}</td><td class="text-end text-nowrap">{{ t.montant !== null && t.montant !== undefined ? m(t.montant, v.devise) : '—' }}</td><td class="text-end">{{ t.coefficient ? '×' + t.coefficient : '—' }}</td></tr>
                          }
                        </tbody>
                      </table>
                    }
                    @if (v.coefficients.length) {
                      <div class="mt-2">
                        @for (k of v.coefficients; track $index) {
                          <span class="badge me-1 mb-1" [class.bg-orange-lt]="k.sens === 'majoration'" [class.bg-green-lt]="k.sens === 'reduction'">
                            {{ k.sens === 'majoration' ? '+' : '−' }}{{ k.tauxPct }} % {{ k.libelle }}@if (k.condition === 'surface_max') { (≤ {{ k.seuil }} m²) }
                          </span>
                        }
                      </div>
                    }
                    @if (v.commentaire) { <div class="text-secondary small mt-2" style="white-space: pre-line"><i class="ti ti-message me-1"></i>{{ v.commentaire }}</div> }
                  </div>
                </div>
              }
            } @else if (!chargement()) {
              <div class="card"><div class="card-body"><div class="empty py-5"><div class="empty-icon"><i class="ti ti-receipt-tax icon"></i></div><p class="empty-title">Choisissez un barème</p></div></div></div>
            }
          </div>
        </div>
      </div>
    </div>
  `,
})
export class BaremesComponent implements OnInit {
  private readonly api = inject(ApiService);
  readonly referentiels = inject(Referentiels);
  private readonly dialogue = inject(Dialogue);
  private readonly toasts = inject(Toasts);
  readonly auth = inject(AuthService);
  readonly modes = MODES_CALCUL;
  readonly periodicites = PERIODICITES;
  readonly criteres = CRITERES;
  readonly typesLieu = TYPES_LIEU;
  readonly j = jour;
  readonly m = montant;
  readonly aujourdhui = jourLocal();
  readonly baremes = signal<Bareme[]>([]);
  readonly refs = signal<ReferencesBaremes | null>(null);
  readonly courantId = signal<number | null>(null);
  readonly courant = computed(() => this.baremes().find((b) => b.id === this.courantId()) ?? null);
  readonly chargement = signal(false);

  ngOnInit(): void {
    this.charger();
    void this.referentiels.charger();
    this.api.get<ReferencesBaremes>('redevances/references').then((r) => this.refs.set(r), (e) => this.toasts.erreur(e));
  }

  async charger(): Promise<void> {
    this.chargement.set(true);
    try {
      const l = await this.api.tout<Bareme>('baremes');
      this.baremes.set(l);
      if (!l.some((b) => b.id === this.courantId())) this.courantId.set(l[0]?.id ?? null);
    } catch (e) {
      this.toasts.erreur(e);
    } finally {
      this.chargement.set(false);
    }
  }

  resume(v: BaremeVersion): string {
    const m = (x?: number | null) => montant(x ?? 0, v.devise);
    const per = { mensuelle: 'mois', trimestrielle: 'trimestre', annuelle: 'an' }[v.periodicite];
    switch (v.modeCalcul) {
      case 'forfait': return `${m(v.montantForfait)} / ${per}`;
      case 'diffusion': return `${m(v.montantParDiffusion)} par diffusion`;
      case 'mixte': return `${m(v.forfaitMinimum)} / ${per} (${v.seuilDiffusions ?? 0} diff. incluses) + ${m(v.montantParDiffusion)} au-delà`;
      default: return `${v.tranches.length} tranche(s), par ${per}`;
    }
  }

  tranche(t: TrancheBareme): string {
    if (t.valeur) return t.critere === 'categorie' ? this.referentiels.libelle('categorie_lieu', t.valeur) : t.valeur;
    const u = t.critere === 'surface_m2' ? ' m²' : ' places';
    if (t.borneMin != null && t.borneMax != null) return `de ${t.borneMin} à ${t.borneMax}${u}`;
    return t.borneMin != null ? `à partir de ${t.borneMin}${u}` : `jusqu'à ${t.borneMax}${u}`;
  }

  private async editer(bareme: Bareme | null): Promise<void> {
    const refs = this.refs();
    if (!refs) return;
    const b = await this.dialogue.ouvrir<Bareme>(VersionDialogComponent, { refs, bareme } satisfies DonneesVersion, 'lg');
    if (b) {
      this.toasts.succes(bareme ? `Version ${b.versions[0]?.numero} créée.` : `Barème « ${b.nom} » créé.`);
      this.courantId.set(b.id);
      this.charger();
    }
  }

  nouveau(): void {
    this.editer(null);
  }

  nouvelleVersion(b: Bareme): void {
    this.editer(b);
  }

  async basculerActif(b: Bareme): Promise<void> {
    try {
      await this.api.modifier<Bareme>('baremes', b.id, { actif: !b.actif });
      this.toasts.succes(b.actif ? 'Barème désactivé : il ne sera plus appliqué aux nouveaux avis.' : 'Barème réactivé.');
    } catch (e) {
      this.toasts.erreur(e);
    }
    this.charger();
  }
}
