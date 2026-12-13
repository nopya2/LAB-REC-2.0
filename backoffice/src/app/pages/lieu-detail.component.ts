import { Component, computed, effect, inject, input, signal, untracked } from '@angular/core';
import { DatePipe, DecimalPipe } from '@angular/common';
import { FormsModule } from '@angular/forms';
import { RouterLink } from '@angular/router';
import { ApiService } from '../core/api.service';
import { Appareil, CouvertureLieu, Diffusion, Lieu, RedevanceLieu, Resume, StatHeure, StatOeuvre, StatPeriode, TYPES_LIEU } from '../core/models';
import { STATUTS_AVIS, montant } from '../core/format';
import { debutJourLocal, jourLocal } from '../core/fuseau';
import { AuthService } from '../core/auth.service';
import { Barre, BarresComponent } from '../charts/barres.component';
import { ColonnesComponent } from '../charts/colonnes.component';
import { HeuresPointeComponent } from '../charts/heures-pointe.component';
import { MiniCarteComponent } from '../charts/mini-carte.component';
import { joursCompletes } from '../charts/series';
import { Dialogue } from '../ui/dialogue';
import { Toasts } from '../ui/toasts';
import { Referentiels } from '../core/referentiels.service';
import { LieuDialogComponent } from './lieux.component';

const JOURS = ['Lundi', 'Mardi', 'Mercredi', 'Jeudi', 'Vendredi', 'Samedi', 'Dimanche'];
/** Au-delà, la couverture n'est pas calculée (même limite que l'API). */
const COUVERTURE_MAX_JOURS = 92;
const BON = 0.9;
const MOYEN = 0.6;

/** Fiche d'un lieu : identité, activité sur la période, redevance, téléphones et couverture. */
@Component({
  selector: 'lr-lieu-detail',
  standalone: true,
  imports: [FormsModule, RouterLink, DatePipe, DecimalPipe, BarresComponent, ColonnesComponent, HeuresPointeComponent, MiniCarteComponent],
  template: `
    <div class="page-header d-print-none">
      <div class="container-xl">
        <div class="row g-2 align-items-center">
          <div class="col">
            <div class="page-pretitle"><a routerLink="/lieux">Lieux</a></div>
            <h2 class="page-title">
              {{ lieu()?.nom ?? 'Lieu' }}
              @if (lieu(); as l) {
                @if (l.actif) { <span class="badge bg-green-lt ms-2"><i class="ti ti-circle-check me-1"></i>Actif</span> }
                @else { <span class="badge bg-secondary-lt ms-2"><i class="ti ti-circle-off me-1"></i>Inactif</span> }
              }
            </h2>
            @if (lieu(); as l) { <div class="text-secondary mt-1">{{ sousTitre(l) }}</div> }
          </div>
          <div class="col-auto ms-auto">
            <div class="btn-list">
              <a class="btn" routerLink="/diffusions" [queryParams]="{ lieu: id(), du: du, au: au, comptees: 1 }"><i class="ti ti-list-details icon"></i>Journal</a>
              <a class="btn" routerLink="/redevances/simulateur" [queryParams]="{ lieu: id() }"><i class="ti ti-calculator icon"></i>Simuler la redevance</a>
              <button class="btn btn-primary" (click)="modifier()" [disabled]="!lieu()"><i class="ti ti-pencil icon"></i>Modifier</button>
            </div>
          </div>
        </div>
      </div>
    </div>

    <div class="page-body">
      <div class="container-xl">
        @if (introuvable()) {
          <div class="empty">
            <div class="empty-icon"><i class="ti ti-building-store icon"></i></div>
            <p class="empty-title">Lieu introuvable</p>
            <div class="empty-action"><a routerLink="/lieux" class="btn btn-primary">Retour aux lieux</a></div>
          </div>
        } @else {
        <div class="card mb-3">
          <div class="card-body">
            <div class="row g-2 align-items-end">
              <div class="col-6 col-md-auto">
                <label class="form-label" for="ld-du">Du</label>
                <input id="ld-du" type="date" class="form-control" [(ngModel)]="du" (change)="periodeRapide = null; chargerPeriode()" />
              </div>
              <div class="col-6 col-md-auto">
                <label class="form-label" for="ld-au">Au</label>
                <input id="ld-au" type="date" class="form-control" [(ngModel)]="au" (change)="periodeRapide = null; chargerPeriode()" />
              </div>
              <div class="col-12 col-md-auto ms-md-auto">
                <div class="btn-group w-100" role="group" aria-label="Période rapide">
                  @for (p of periodes; track p[0]) {
                    <button type="button" class="btn" [class.active]="periodeRapide === p[0]" (click)="choisirPeriode(p[0])">{{ p[1] }}</button>
                  }
                </div>
              </div>
            </div>
          </div>
          @if (chargement()) { <div class="progress progress-sm lr-chargement"><div class="progress-bar progress-bar-indeterminate"></div></div> }
        </div>

        <div class="row row-deck row-cards mb-3">
          @for (k of indicateurs(); track k.libelle) {
            <div class="col-sm-6 col-lg">
              <div class="card card-sm">
                <div class="card-body">
                  <div class="row align-items-center">
                    <div class="col-auto"><span class="avatar" [class]="k.couleur"><i class="ti icon" [class]="k.icone"></i></span></div>
                    <div class="col">
                      <div class="h2 mb-0 font-weight-medium">{{ k.valeur }}</div>
                      <div class="text-secondary">{{ k.libelle }}</div>
                    </div>
                  </div>
                </div>
              </div>
            </div>
          }
        </div>

        <div class="row row-cards">
          <div class="col-lg-8">
            <div class="card">
              <div class="card-header"><h3 class="card-title">Diffusions par jour <span class="card-subtitle ms-2">heure de Libreville</span></h3></div>
              <div class="card-body"><lr-colonnes [points]="points()" /></div>
            </div>
            <div class="card mt-3">
              <div class="card-header"><h3 class="card-title">Titres les plus diffusés</h3></div>
              <div class="card-body"><lr-barres [items]="barresOeuvres()" /></div>
            </div>
          </div>

          <div class="col-lg-4">
            <div class="card">
              <div class="card-header"><h3 class="card-title">Fiche</h3></div>
              @if (lieu(); as l) {
                @if (l.latitude != null && l.longitude != null) {
                  <div class="card-body pb-0"><lr-mini-carte [latitude]="l.latitude" [longitude]="l.longitude" /></div>
                }
                <div class="card-body">
                  <dl class="row mb-0 lr-fiche">
                    <dt class="col-5">Adresse</dt><dd class="col-7">{{ l.adresse || '—' }}@if (zone(l)) { <div class="text-secondary small">{{ zone(l) }}</div> }</dd>
                    <dt class="col-5">Exploitant</dt><dd class="col-7">{{ l.exploitantNom || '—' }}@if (l.exploitantTelephone) { <div><a [href]="'tel:' + l.exploitantTelephone">{{ l.exploitantTelephone }}</a></div> }</dd>
                    <dt class="col-5">Catégorie</dt><dd class="col-7">{{ l.categorie ? referentiels.libelle('categorie_lieu', l.categorie) : '—' }}</dd>
                    <dt class="col-5">Surface</dt><dd class="col-7">{{ l.surfaceM2 != null ? l.surfaceM2 + ' m²' : '—' }}</dd>
                    <dt class="col-5">Places</dt><dd class="col-7">{{ l.nbPlaces ?? '—' }}</dd>
                    @if (caracteristiques(l).length) {
                      <dt class="col-5">Particularités</dt><dd class="col-7">@for (c of caracteristiques(l); track c) { <span class="badge bg-secondary-lt me-1 mb-1">{{ c }}</span> }</dd>
                    }
                    <dt class="col-5">Barème</dt><dd class="col-7">{{ l.baremeImpose?.nom ?? 'Selon le type' }}</dd>
                    @if (l.latitude == null) { <dt class="col-5">GPS</dt><dd class="col-7 text-secondary">Non renseigné</dd> }
                  </dl>
                </div>
                <div class="card-body border-top">
                  <div class="subheader mb-2">Heures d'ouverture</div>
                  @if (horaires(l); as h) {
                    <table class="table table-sm table-borderless mb-0 small">
                      <tbody>
                        @for (j of h; track j.jour) {
                          <tr><td class="ps-0 w-1 text-nowrap">{{ j.jour }}</td><td [class.text-secondary]="!j.plages">{{ j.plages ?? 'Fermé' }}</td></tr>
                        }
                      </tbody>
                    </table>
                  } @else {
                    <p class="text-secondary small mb-0">Non renseignées : la couverture ne peut pas être rapportée aux heures d'ouverture.</p>
                  }
                </div>
              } @else {
                <div class="card-body"><div class="placeholder-glow"><span class="placeholder col-8"></span><span class="placeholder col-6"></span></div></div>
              }
            </div>
          </div>

          <div class="col-lg-6">
            <div class="card">
              <div class="card-header"><h3 class="card-title">Heures de pointe <span class="card-subtitle ms-2">diffusions selon le jour et l'heure</span></h3></div>
              <div class="card-body"><lr-heures-pointe [donnees]="heures()" /></div>
            </div>
          </div>

          <div class="col-lg-6">
            <div class="card">
              <div class="card-header">
                <h3 class="card-title">Redevance</h3>
                <div class="card-actions"><a routerLink="/redevances/avis" [queryParams]="{ lieu: id() }">Tous les avis</a></div>
              </div>
              @if (redevance(); as r) {
                <div class="card-body">
                  @if (r.estimation; as e) {
                    <div class="d-flex align-items-baseline gap-2">
                      <div class="h2 mb-0">{{ fmtMontant(e.montant, e.devise) }}</div>
                      <div class="text-secondary">estimés pour {{ e.periode }}</div>
                    </div>
                    <div class="text-secondary small mt-1">{{ e.nbDiffusions | number }} diffusion(s) comptée(s) à ce jour · barème {{ e.bareme }}</div>
                  } @else {
                    <p class="text-secondary mb-0">Aucun barème ne s'applique à ce lieu pour la période en cours.</p>
                  }
                </div>
                <div class="card-body border-top">
                  @if (r.impayes.length) {
                    <div class="text-danger fw-medium mb-2"><i class="ti ti-alert-triangle me-1"></i>{{ fmtMontant(r.totalImpaye) }} restent dus sur {{ r.impayes.length }} avis</div>
                    <div class="list-group list-group-flush">
                      @for (a of r.impayes; track a.id) {
                        <a class="list-group-item list-group-item-action px-0" routerLink="/redevances/avis" [queryParams]="{ lieu: id() }">
                          <div class="d-flex justify-content-between gap-2">
                            <span>{{ a.numero ?? 'Avis ' + a.id }} · {{ a.periode }}</span>
                            <span class="text-nowrap">{{ fmtMontant(a.resteAPayer, a.devise) }}</span>
                          </div>
                          <div class="small mt-1">
                            <span class="badge" [class]="statutAvis(a.statut).classe"><i class="ti me-1" [class]="statutAvis(a.statut).icone"></i>{{ statutAvis(a.statut).libelle }}</span>
                            @if (a.dateEcheance) { <span class="text-secondary ms-1">échéance {{ a.dateEcheance | date: 'dd/MM/yyyy' }}</span> }
                          </div>
                        </a>
                      }
                    </div>
                  } @else if (r.dernierAvis) {
                    @let a = r.dernierAvis;
                    <div class="text-success"><i class="ti ti-circle-check me-1"></i>À jour : aucun avis impayé.</div>
                    <div class="text-secondary small mt-1">Dernier avis : {{ a.numero ?? a.id }} ({{ a.periode }}), {{ statutAvis(a.statut).libelle.toLowerCase() }}.</div>
                  } @else {
                    <div class="text-secondary">Aucun avis émis pour ce lieu.</div>
                  }
                </div>
              } @else {
                <div class="card-body text-secondary">Chargement…</div>
              }
            </div>
          </div>

          <div class="col-lg-6">
            <div class="card">
              <div class="card-header">
                <h3 class="card-title">Téléphones</h3>
                <div class="card-actions"><a routerLink="/appareils">Gérer les appareils</a></div>
              </div>
              @if (appareils().length) {
                <div class="list-group list-group-flush">
                  @for (a of appareils(); track a.id) {
                    <div class="list-group-item">
                      <div class="d-flex justify-content-between align-items-start gap-2">
                        <div>
                          <div class="fw-medium">{{ a.nom || a.modele || a.identifiant }}</div>
                          <div class="text-secondary small">
                            {{ a.modele ?? '' }}@if (a.dernierContact) { · contact {{ a.dernierContact | date: 'dd/MM HH:mm' }} }
                            @if (a.batteriePct != null) { · <i class="ti ti-battery-2"></i> {{ a.batteriePct }} % }
                          </div>
                        </div>
                        @switch (a.etat) {
                          @case ('actif') { <span class="badge bg-green-lt"><span class="status-dot status-dot-animated status-green me-1"></span>En écoute</span> }
                          @case ('inactif') { <span class="badge bg-red-lt"><i class="ti ti-plug-connected-x me-1"></i>Inactif</span> }
                          @case ('arrete') { <span class="badge bg-secondary-lt"><i class="ti ti-player-pause me-1"></i>Écoute arrêtée</span> }
                          @default { <span class="badge bg-secondary-lt"><i class="ti ti-question-mark me-1"></i>Jamais vu</span> }
                        }
                      </div>
                    </div>
                  }
                </div>
              } @else {
                <div class="card-body">
                  <div class="text-secondary"><i class="ti ti-device-mobile-off me-1"></i>Aucun téléphone affecté : les diffusions de ce lieu ne sont pas surveillées.</div>
                  @if (auth.estAdmin()) { <a routerLink="/appareils" class="btn btn-sm mt-2"><i class="ti ti-qrcode icon"></i>Enrôler un téléphone</a> }
                </div>
              }
            </div>
          </div>

          <div class="col-lg-6">
            <div class="card">
              <div class="card-header">
                <h3 class="card-title">Couverture d'écoute</h3>
                <div class="card-actions"><a routerLink="/couverture" [queryParams]="{ lieu: id() }">Détail</a></div>
              </div>
              @if (!couvertureCalculable()) {
                <div class="card-body text-secondary">Choisissez une période de {{ maxJours }} jours au plus pour calculer la couverture.</div>
              } @else if (couverture()) {
                @let c = couverture()!;
                <div class="table-responsive lr-defile">
                  <table class="table table-vcenter card-table table-sm">
                    <thead class="sticky-top"><tr><th>Jour</th><th class="text-end">{{ c.horairesDefinis ? 'Ouverture' : 'Écoute' }}</th><th>Couverture</th></tr></thead>
                    <tbody>
                      @for (j of joursCouverture(); track j.jour) {
                        <tr>
                          <td class="text-nowrap">{{ j.jour | date: 'EEE dd/MM' }}</td>
                          <td class="text-end text-nowrap text-secondary">{{ heuresMin(c.horairesDefinis ? j.minutesOuverture : j.minutesCouvertes) }}</td>
                          <td style="min-width: 10rem">
                            @if (c.horairesDefinis && j.minutesOuverture > 0) {
                              @let t = j.minutesCouvertesOuverture / j.minutesOuverture;
                              <div class="d-flex align-items-center gap-2">
                                <span class="small text-nowrap" [class]="'text-' + statutCouverture(t).couleur" [title]="statutCouverture(t).libelle"><i class="ti me-1" [class]="statutCouverture(t).icone"></i>{{ t * 100 | number: '1.0-0' }} %</span>
                                <div class="progress progress-sm flex-fill" role="progressbar" [attr.aria-valuenow]="t * 100" aria-valuemin="0" aria-valuemax="100" [attr.aria-label]="statutCouverture(t).libelle">
                                  <div class="progress-bar" [class]="'bg-' + statutCouverture(t).couleur" [style.width.%]="t * 100"></div>
                                </div>
                              </div>
                            } @else if (c.horairesDefinis) {
                              <span class="text-secondary small">Fermé</span>
                            } @else {
                              <span class="text-secondary small">{{ j.minutesCouvertes > 0 ? 'Écouté' : 'Rien reçu' }}</span>
                            }
                          </td>
                        </tr>
                      }
                    </tbody>
                  </table>
                </div>
              } @else {
                <div class="card-body text-secondary">Chargement…</div>
              }
            </div>
          </div>

          <div class="col-12">
            <div class="card">
              <div class="card-header">
                <h3 class="card-title">Dernières diffusions</h3>
                <div class="card-actions"><a routerLink="/diffusions" [queryParams]="{ lieu: id(), du: du, au: au }">Tout le journal</a></div>
              </div>
              @if (dernieres().length) {
                <div class="table-responsive">
                  <table class="table table-vcenter card-table table-sm">
                    <thead><tr><th>Début</th><th>Titre</th><th class="text-end">Durée</th></tr></thead>
                    <tbody>
                      @for (d of dernieres(); track d.id) {
                        <tr>
                          <td class="text-nowrap text-secondary">{{ d.debut | date: 'dd/MM HH:mm' }}</td>
                          <td><a [routerLink]="['/oeuvres', d.oeuvre.id]">{{ d.oeuvre.titre }}</a><div class="text-secondary small">{{ d.oeuvre.artiste }}</div></td>
                          <td class="text-end text-nowrap">{{ duree(d.dureeSecondes) }}</td>
                        </tr>
                      }
                    </tbody>
                  </table>
                </div>
              } @else {
                <div class="card-body text-secondary">Aucune diffusion sur la période.</div>
              }
            </div>
          </div>
        </div>
        }
      </div>
    </div>
  `,
  styles: `
    .lr-fiche dt { font-weight: 500; color: var(--tblr-secondary); }
    .lr-fiche dd { margin-bottom: .5rem; }
    .lr-defile { max-height: 22rem; overflow-y: auto; }
  `,
})
export class LieuDetailComponent {
  private readonly api = inject(ApiService);
  private readonly toasts = inject(Toasts);
  private readonly dialogue = inject(Dialogue);
  readonly auth = inject(AuthService);
  readonly referentiels = inject(Referentiels);

  /** Paramètre de route :id (withComponentInputBinding). */
  readonly id = input.required<string>();
  readonly maxJours = COUVERTURE_MAX_JOURS;

  du = jourLocal(new Date(Date.now() - 29 * 86400_000));
  au = jourLocal();
  periodeRapide: string | null = '30';
  readonly periodes: [string, string][] = [['7', '7 jours'], ['30', '30 jours'], ['90', '90 jours']];

  readonly lieu = signal<Lieu | null>(null);
  readonly introuvable = signal(false);
  readonly resume = signal<Resume | null>(null);
  readonly oeuvres = signal<StatOeuvre[]>([]);
  readonly serie = signal<StatPeriode[]>([]);
  readonly heures = signal<StatHeure[]>([]);
  readonly couverture = signal<CouvertureLieu | null>(null);
  readonly couvertureCalculable = signal(true);
  readonly redevance = signal<RedevanceLieu | null>(null);
  readonly appareils = signal<Appareil[]>([]);
  readonly dernieres = signal<Diffusion[]>([]);
  readonly chargement = signal(false);
  private readonly bornes = signal<[string, string]>([this.du, this.au]);

  private readonly nombre = new Intl.NumberFormat('fr-FR', { maximumFractionDigits: 1 });

  readonly indicateurs = computed(() => {
    const r = this.resume();
    const c = this.couverture();
    const reste = this.redevance()?.totalImpaye ?? 0;
    const n = (v: number) => this.nombre.format(v);
    return [
      { libelle: 'diffusions comptées', valeur: n(r?.diffusions ?? 0), icone: 'ti-playlist', couleur: 'bg-primary text-white' },
      { libelle: 'œuvres distinctes', valeur: n(r?.oeuvres ?? 0), icone: 'ti-music', couleur: 'bg-green text-white' },
      { libelle: 'de musique identifiée', valeur: n((r?.dureeSecondes ?? 0) / 3600) + ' h', icone: 'ti-clock-hour-4', couleur: 'bg-azure text-white' },
      {
        libelle: c?.taux != null ? 'des heures d\'ouverture écoutées' : 'couverture (horaires non renseignés)',
        valeur: c?.taux != null ? Math.round(c.taux * 100) + ' %' : '—',
        icone: 'ti-ear', couleur: 'bg-purple text-white',
      },
      { libelle: reste > 0 ? 'restent dus' : 'aucun impayé', valeur: montant(reste), icone: reste > 0 ? 'ti-alert-triangle' : 'ti-receipt', couleur: reste > 0 ? 'bg-red text-white' : 'bg-secondary text-white' },
    ];
  });

  readonly barresOeuvres = computed<Barre[]>(() =>
    this.oeuvres().map((o) => ({
      libelle: o.titre,
      sous: o.artiste,
      valeur: o.diffusions,
      detail: `${Math.round(o.dureeSecondes / 60)} min${o.isrc ? ' · ' + o.isrc : ''}`,
      lien: `/oeuvres/${o.oeuvreId}`,
    })),
  );

  readonly points = computed(() => joursCompletes(this.serie(), ...this.bornes()));

  readonly joursCouverture = computed(() => [...(this.couverture()?.jours ?? [])].reverse());

  constructor() {
    // Le même composant sert quand on passe d'un lieu à l'autre : on recharge à chaque changement d'id.
    effect(() => {
      const id = Number(this.id());
      untracked(() => void this.chargerLieu(id));
    });
  }

  private get lieuId(): number {
    return Number(this.id());
  }

  async chargerLieu(id: number): Promise<void> {
    window.scrollTo({ top: 0 });
    void this.referentiels.charger();
    this.introuvable.set(false);
    this.lieu.set(null);
    this.redevance.set(null);
    try {
      this.lieu.set(await this.api.get<Lieu>(`lieux/${id}`));
    } catch {
      this.introuvable.set(true);
      return;
    }
    this.api.redevanceLieu(id).then((r) => this.redevance.set(r)).catch(() => undefined);
    this.api.tout<Appareil>('appareils', { lieu: id }).then((a) => this.appareils.set(a)).catch(() => this.appareils.set([]));
    await this.chargerPeriode();
  }

  choisirPeriode(p: string): void {
    this.periodeRapide = p;
    this.du = jourLocal(new Date(Date.now() - (Number(p) - 1) * 86400_000));
    this.au = jourLocal();
    void this.chargerPeriode();
  }

  async chargerPeriode(): Promise<void> {
    if (!this.du || !this.au || this.du > this.au) return;
    const id = this.lieuId;
    const f = { du: this.du, au: this.au, lieu: id };
    const jours = (Date.parse(this.au) - Date.parse(this.du)) / 86400_000 + 1;
    this.chargement.set(true);
    try {
      const [r, o, s, h, d] = await Promise.all([
        this.api.resume(f),
        this.api.statsOeuvres(f, 10),
        this.api.statsPeriode(f, 'jour'),
        this.api.heures(f),
        this.api.liste<Diffusion>('diffusions', {
          lieu: id, itemsPerPage: 10, 'order[debut]': 'desc',
          'debut[after]': debutJourLocal(this.du), 'debut[strictly_before]': debutJourLocal(this.au, 1),
        }),
      ]);
      this.resume.set(r);
      this.oeuvres.set(o);
      this.serie.set(s);
      this.heures.set(h);
      this.dernieres.set(d.items);
      this.bornes.set([this.du, this.au]);
      this.couvertureCalculable.set(jours <= COUVERTURE_MAX_JOURS);
      this.couverture.set(null);
      if (jours <= COUVERTURE_MAX_JOURS) {
        const c = await this.api.couverture(this.du, this.au, id);
        this.couverture.set(c.lieux.find((l) => l.lieu.id === id) ?? null);
      }
    } catch (e) {
      this.toasts.erreur(e);
    } finally {
      this.chargement.set(false);
    }
  }

  async modifier(): Promise<void> {
    const l = this.lieu();
    if (l && (await this.dialogue.ouvrir<boolean>(LieuDialogComponent, l, 'lg'))) {
      this.toasts.succes('Lieu modifié.');
      await this.chargerLieu(l.id);
    }
  }

  sousTitre(l: Lieu): string {
    return [TYPES_LIEU[l.type] ?? l.type, l.categorie ? this.referentiels.libelle('categorie_lieu', l.categorie) : null, this.zone(l)].filter(Boolean).join(' · ');
  }

  zone(l: Lieu): string {
    return [l.quartier, l.ville].filter(Boolean).join(', ');
  }

  caracteristiques(l: Lieu): string[] {
    return [l.musiqueLive && 'Musique live', l.soirees && 'Soirées', l.ouvertureNuit && 'Ouvert la nuit', l.saisonnier && 'Saisonnier'].filter((c): c is string => !!c);
  }

  horaires(l: Lieu): { jour: string; plages: string | null }[] | null {
    if (!l.horaires) return null;
    return JOURS.map((jour, i) => {
      const p = l.horaires?.[String(i + 1)] ?? [];
      return { jour, plages: p.length ? p.map(([a, b]) => `${a} – ${b}`).join(', ') : null };
    });
  }

  statutAvis(s: string): { libelle: string; classe: string; icone: string } {
    return STATUTS_AVIS[s as keyof typeof STATUTS_AVIS] ?? { libelle: s, classe: 'bg-secondary-lt', icone: 'ti-file' };
  }

  statutCouverture(t: number): { couleur: string; icone: string; libelle: string } {
    if (t >= BON) return { couleur: 'green', icone: 'ti-circle-check', libelle: 'Bien couvert' };
    if (t >= MOYEN) return { couleur: 'yellow', icone: 'ti-alert-circle', libelle: 'Couverture partielle' };
    return { couleur: 'red', icone: 'ti-alert-triangle', libelle: 'Couverture faible' };
  }

  fmtMontant(v: number, devise = 'XAF'): string {
    return montant(v, devise);
  }

  heuresMin(min: number): string {
    const h = Math.floor(min / 60);
    const m = Math.round(min % 60);
    return h ? `${h} h ${String(m).padStart(2, '0')}` : `${m} min`;
  }

  duree(s: number): string {
    const m = Math.floor(s / 60);
    return m ? `${m} min ${String(Math.round(s % 60)).padStart(2, '0')}` : `${Math.round(s)} s`;
  }
}
