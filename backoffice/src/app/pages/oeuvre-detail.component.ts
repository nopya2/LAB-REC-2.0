import { Component, computed, effect, inject, input, signal, untracked } from '@angular/core';
import { DatePipe, DecimalPipe } from '@angular/common';
import { FormsModule } from '@angular/forms';
import { RouterLink } from '@angular/router';
import { ApiService } from '../core/api.service';
import { AuthService } from '../core/auth.service';
import { Diffusion, ORIGINES, Oeuvre, ROLES_AYANT_DROIT, Resume, RevenusOeuvre, StatHeure, StatLieu, StatPeriode, TYPES_LIEU } from '../core/models';
import { STATUTS_INDEXATION, montant } from '../core/format';
import { debutJourLocal, jourLocal } from '../core/fuseau';
import { Barre, BarresComponent } from '../charts/barres.component';
import { ColonnesComponent } from '../charts/colonnes.component';
import { HeuresPointeComponent } from '../charts/heures-pointe.component';
import { joursCompletes } from '../charts/series';
import { Dialogue } from '../ui/dialogue';
import { Toasts } from '../ui/toasts';
import { Referentiels } from '../core/referentiels.service';
import { OeuvreDialogComponent } from './oeuvre-dialog.component';

/** Fiche d'une œuvre : métadonnées, ayants droit, où et quand elle est diffusée, ce qu'elle a rapporté. */
@Component({
  selector: 'lr-oeuvre-detail',
  standalone: true,
  imports: [FormsModule, RouterLink, DatePipe, DecimalPipe, BarresComponent, ColonnesComponent, HeuresPointeComponent],
  template: `
    <div class="page-header d-print-none">
      <div class="container-xl">
        <div class="row g-2 align-items-center">
          <div class="col">
            <div class="page-pretitle"><a routerLink="/catalogue">Catalogue</a></div>
            <h2 class="page-title">
              {{ oeuvre()?.titre ?? 'Œuvre' }}
              @if (oeuvre(); as o) {
                <span class="badge ms-2" [class]="statut(o).badge" [title]="o.messageIndexation ?? ''"><i class="ti me-1" [class]="statut(o).icone"></i>{{ statut(o).libelle }}</span>
              }
            </h2>
            @if (oeuvre(); as o) { <div class="text-secondary mt-1">{{ [o.artiste, o.album, o.isrc].filter(estRempli).join(' · ') }}</div> }
          </div>
          <div class="col-auto ms-auto">
            <div class="btn-list">
              <a class="btn" routerLink="/diffusions" [queryParams]="{ oeuvre: id(), du: du, au: au, comptees: 1 }"><i class="ti ti-list-details icon"></i>Journal</a>
              <a class="btn" routerLink="/cles" [queryParams]="{ oeuvre: id() }"><i class="ti ti-users icon"></i>Clés de répartition</a>
              @if (auth.estAdmin()) {
                <button class="btn btn-primary" (click)="modifier()" [disabled]="!oeuvre()"><i class="ti ti-pencil icon"></i>Modifier</button>
              }
            </div>
          </div>
        </div>
      </div>
    </div>

    <div class="page-body">
      <div class="container-xl">
        @if (introuvable()) {
          <div class="empty">
            <div class="empty-icon"><i class="ti ti-music-off icon"></i></div>
            <p class="empty-title">Œuvre introuvable</p>
            <div class="empty-action"><a routerLink="/catalogue" class="btn btn-primary">Retour au catalogue</a></div>
          </div>
        } @else {
        <div class="card mb-3">
          <div class="card-body">
            <div class="row g-2 align-items-end">
              <div class="col-6 col-md-auto">
                <label class="form-label" for="od-du">Du</label>
                <input id="od-du" type="date" class="form-control" [(ngModel)]="du" (change)="periodeRapide = null; chargerPeriode()" />
              </div>
              <div class="col-6 col-md-auto">
                <label class="form-label" for="od-au">Au</label>
                <input id="od-au" type="date" class="form-control" [(ngModel)]="au" (change)="periodeRapide = null; chargerPeriode()" />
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
              <div class="card-header"><h3 class="card-title">Diffusions par jour <span class="card-subtitle ms-2">tous lieux, heure de Libreville</span></h3></div>
              <div class="card-body"><lr-colonnes [points]="points()" /></div>
            </div>
            <div class="card mt-3">
              <div class="card-header"><h3 class="card-title">Lieux qui la diffusent le plus</h3></div>
              <div class="card-body"><lr-barres [items]="barresLieux()" /></div>
            </div>
          </div>

          <div class="col-lg-4">
            <div class="card">
              <div class="card-header"><h3 class="card-title">Fiche</h3></div>
              @if (oeuvre(); as o) {
                <div class="card-body">
                  <dl class="row mb-0 lr-fiche">
                    <dt class="col-5">Artiste</dt><dd class="col-7">{{ o.artiste }}</dd>
                    <dt class="col-5">Album</dt><dd class="col-7">{{ o.album || '—' }}</dd>
                    <dt class="col-5">ISRC</dt><dd class="col-7">{{ o.isrc || '—' }}</dd>
                    <dt class="col-5">Origine</dt><dd class="col-7">{{ o.origine ? origines[o.origine] : '—' }}</dd>
                    <dt class="col-5">Genre</dt><dd class="col-7">{{ o.genre ? referentiels.libelle('genre_musical', o.genre) : '—' }}</dd>
                    <dt class="col-5">Langue</dt><dd class="col-7">{{ o.langue ? referentiels.libelle('langue', o.langue) : '—' }}</dd>
                    <dt class="col-5">Durée</dt><dd class="col-7">{{ duree(o.dureeSecondes) }}</dd>
                    <dt class="col-5">Empreintes</dt>
                    <dd class="col-7">
                      @if (o.statutIndexation === 'indexee') { {{ o.nbEmpreintes | number }}@if (o.indexeeLe) { <div class="text-secondary small">indexée le {{ o.indexeeLe | date: 'dd/MM/yyyy' }}</div> } }
                      @else { {{ statut(o).libelle }}@if (o.messageIndexation) { <div class="text-secondary small">{{ o.messageIndexation }}</div> } }
                    </dd>
                    @if (o.nomFichierOriginal) { <dt class="col-5">Fichier</dt><dd class="col-7 text-break small">{{ o.nomFichierOriginal }}</dd> }
                    <dt class="col-5">Au catalogue</dt><dd class="col-7">depuis le {{ o.createdAt | date: 'dd/MM/yyyy' }}</dd>
                  </dl>
                </div>
                <div class="card-body border-top">
                  <div class="d-flex align-items-center mb-2">
                    <div class="subheader">Ayants droit</div>
                    @if (o.clesCompletes) { <span class="badge bg-green-lt ms-auto"><i class="ti ti-circle-check me-1"></i>Clés complètes</span> }
                    @else { <a class="badge bg-orange-lt ms-auto" routerLink="/cles" [queryParams]="{ oeuvre: o.id }" title="Les sommes de cette œuvre restent sur le compte d'attente"><i class="ti ti-alert-triangle me-1"></i>Clés incomplètes</a> }
                  </div>
                  @if (o.ayantsDroit.length) {
                    <table class="table table-sm table-borderless mb-0 small">
                      <tbody>
                        @for (a of o.ayantsDroit; track a.id + a.role) {
                          <tr><td class="ps-0">{{ a.nom }}</td><td class="text-secondary">{{ role(a.role) }}</td><td class="text-end pe-0">{{ a.part | number: '1.0-2' }} %</td></tr>
                        }
                      </tbody>
                    </table>
                  } @else {
                    <p class="text-secondary small mb-0">Aucun ayant droit déclaré.</p>
                  }
                </div>
              } @else {
                <div class="card-body"><div class="placeholder-glow"><span class="placeholder col-8"></span><span class="placeholder col-6"></span></div></div>
              }
            </div>
          </div>

          <div class="col-lg-6">
            <div class="card">
              <div class="card-header"><h3 class="card-title">Heures de diffusion <span class="card-subtitle ms-2">selon le jour et l'heure</span></h3></div>
              <div class="card-body"><lr-heures-pointe [donnees]="heures()" /></div>
            </div>
          </div>

          <div class="col-lg-6">
            <div class="card">
              <div class="card-header">
                <h3 class="card-title">Revenus répartis <span class="card-subtitle ms-2">répartitions validées, depuis le début</span></h3>
                <div class="card-actions"><a routerLink="/redevances/repartitions">Répartitions</a></div>
              </div>
              @if (revenus(); as r) {
                @if (r.parAyantDroit.length) {
                  <div class="table-responsive">
                    <table class="table table-vcenter card-table table-sm">
                      <thead><tr><th>Bénéficiaire</th><th>Rôle</th><th class="text-end">Montant</th></tr></thead>
                      <tbody>
                        @for (a of r.parAyantDroit; track $index) {
                          <tr>
                            <td>@if (a.ayantDroit) { {{ a.ayantDroit.nom }} } @else { <span class="text-orange"><i class="ti ti-hourglass me-1"></i>Compte d'attente</span> }</td>
                            <td class="text-secondary">{{ a.role ? role(a.role) : '—' }}</td>
                            <td class="text-end text-nowrap">{{ fmtMontant(a.montant, r.devise) }}</td>
                          </tr>
                        }
                      </tbody>
                      <tfoot><tr><th colspan="2">Total</th><th class="text-end text-nowrap">{{ fmtMontant(r.total, r.devise) }}</th></tr></tfoot>
                    </table>
                  </div>
                  <div class="card-body border-top">
                    <div class="subheader mb-2">Par répartition</div>
                    @for (p of r.parRepartition; track p.id) {
                      <div class="d-flex justify-content-between small py-1">
                        <span>Encaissements du {{ p.encaisseDu | date: 'dd/MM/yyyy' }} au {{ p.encaisseAu | date: 'dd/MM/yyyy' }}</span>
                        <span class="text-nowrap">{{ fmtMontant(p.montant, r.devise) }}</span>
                      </div>
                    }
                  </div>
                } @else {
                  <div class="card-body text-secondary">Rien de réparti pour cette œuvre pour l'instant.</div>
                }
                @if (r.brouillon > 0) {
                  <div class="card-footer text-secondary small"><i class="ti ti-file-pencil me-1"></i>{{ fmtMontant(r.brouillon, r.devise) }} dans des répartitions en brouillon, pas encore validées.</div>
                }
              } @else {
                <div class="card-body text-secondary">Chargement…</div>
              }
            </div>
          </div>

          <div class="col-12">
            <div class="card">
              <div class="card-header">
                <h3 class="card-title">Dernières diffusions</h3>
                <div class="card-actions"><a routerLink="/diffusions" [queryParams]="{ oeuvre: id(), du: du, au: au }">Tout le journal</a></div>
              </div>
              @if (dernieres().length) {
                <div class="table-responsive">
                  <table class="table table-vcenter card-table table-sm">
                    <thead><tr><th>Début</th><th>Lieu</th><th class="text-end">Durée</th></tr></thead>
                    <tbody>
                      @for (d of dernieres(); track d.id) {
                        <tr>
                          <td class="text-nowrap text-secondary">{{ d.debut | date: 'dd/MM HH:mm' }}</td>
                          <td><a [routerLink]="['/lieux', d.lieu.id]">{{ d.lieu.nom }}</a><div class="text-secondary small">{{ typeLieu(d.lieu.type) }}{{ d.lieu.ville ? ' · ' + d.lieu.ville : '' }}</div></td>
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
  `,
})
export class OeuvreDetailComponent {
  private readonly api = inject(ApiService);
  private readonly toasts = inject(Toasts);
  private readonly dialogue = inject(Dialogue);
  readonly auth = inject(AuthService);
  readonly referentiels = inject(Referentiels);
  readonly origines = ORIGINES;

  /** Paramètre de route :id. */
  readonly id = input.required<string>();

  du = jourLocal(new Date(Date.now() - 29 * 86400_000));
  au = jourLocal();
  periodeRapide: string | null = '30';
  readonly periodes: [string, string][] = [['7', '7 jours'], ['30', '30 jours'], ['90', '90 jours'], ['365', '12 mois']];

  readonly oeuvre = signal<Oeuvre | null>(null);
  readonly introuvable = signal(false);
  readonly resume = signal<Resume | null>(null);
  readonly lieux = signal<StatLieu[]>([]);
  readonly serie = signal<StatPeriode[]>([]);
  readonly heures = signal<StatHeure[]>([]);
  readonly revenus = signal<RevenusOeuvre | null>(null);
  readonly dernieres = signal<Diffusion[]>([]);
  readonly chargement = signal(false);
  private readonly bornes = signal<[string, string]>([this.du, this.au]);
  private readonly nombre = new Intl.NumberFormat('fr-FR', { maximumFractionDigits: 1 });

  readonly estRempli = (v: unknown): boolean => !!v;

  readonly indicateurs = computed(() => {
    const r = this.resume();
    const rev = this.revenus();
    const n = (v: number) => this.nombre.format(v);
    return [
      { libelle: 'diffusions comptées', valeur: n(r?.diffusions ?? 0), icone: 'ti-playlist', couleur: 'bg-primary text-white' },
      { libelle: 'lieux', valeur: n(r?.lieux ?? 0), icone: 'ti-building-store', couleur: 'bg-orange text-white' },
      { libelle: 'de diffusion identifiée', valeur: n((r?.dureeSecondes ?? 0) / 3600) + ' h', icone: 'ti-clock-hour-4', couleur: 'bg-azure text-white' },
      { libelle: 'répartis aux ayants droit', valeur: montant((rev?.total ?? 0) - (rev?.attente ?? 0)), icone: 'ti-coins', couleur: 'bg-green text-white' },
      {
        libelle: 'en compte d\'attente',
        valeur: montant(rev?.attente ?? 0),
        icone: (rev?.attente ?? 0) > 0 ? 'ti-hourglass' : 'ti-circle-check',
        couleur: (rev?.attente ?? 0) > 0 ? 'bg-yellow text-white' : 'bg-secondary text-white',
      },
    ];
  });

  readonly barresLieux = computed<Barre[]>(() =>
    this.lieux().slice(0, 10).map((l) => ({
      libelle: l.nom,
      sous: [TYPES_LIEU[l.type] ?? l.type, l.ville].filter(Boolean).join(' · '),
      valeur: l.diffusions,
      lien: `/lieux/${l.lieuId}`,
    })),
  );

  readonly points = computed(() => joursCompletes(this.serie(), ...this.bornes()));

  constructor() {
    effect(() => {
      const id = Number(this.id());
      untracked(() => void this.chargerOeuvre(id));
    });
  }

  async chargerOeuvre(id: number): Promise<void> {
    window.scrollTo({ top: 0 });
    void this.referentiels.charger();
    this.introuvable.set(false);
    this.oeuvre.set(null);
    this.revenus.set(null);
    try {
      this.oeuvre.set(await this.api.get<Oeuvre>(`oeuvres/${id}`));
    } catch {
      this.introuvable.set(true);
      return;
    }
    this.api.revenusOeuvre(id).then((r) => this.revenus.set(r)).catch(() => undefined);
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
    const id = Number(this.id());
    const f = { du: this.du, au: this.au, oeuvre: id };
    this.chargement.set(true);
    try {
      const [r, l, s, h, d] = await Promise.all([
        this.api.resume(f),
        this.api.statsLieux(f),
        this.api.statsPeriode(f, 'jour'),
        this.api.heures(f),
        this.api.liste<Diffusion>('diffusions', {
          oeuvre: id, itemsPerPage: 10, 'order[debut]': 'desc',
          'debut[after]': debutJourLocal(this.du), 'debut[strictly_before]': debutJourLocal(this.au, 1),
        }),
      ]);
      this.resume.set(r);
      this.lieux.set(l);
      this.serie.set(s);
      this.heures.set(h);
      this.dernieres.set(d.items);
      this.bornes.set([this.du, this.au]);
    } catch (e) {
      this.toasts.erreur(e);
    } finally {
      this.chargement.set(false);
    }
  }

  async modifier(): Promise<void> {
    const o = this.oeuvre();
    if (o && (await this.dialogue.ouvrir<boolean>(OeuvreDialogComponent, o, 'lg'))) {
      this.toasts.succes('Œuvre modifiée.');
      await this.chargerOeuvre(o.id);
    }
  }

  statut(o: Oeuvre) {
    return STATUTS_INDEXATION[o.statutIndexation] ?? STATUTS_INDEXATION.sans_audio;
  }

  role(r: string): string {
    return ROLES_AYANT_DROIT[r as keyof typeof ROLES_AYANT_DROIT] ?? r;
  }

  typeLieu(t: string): string {
    return TYPES_LIEU[t] ?? t;
  }

  fmtMontant(v: number, devise = 'XAF'): string {
    return montant(v, devise);
  }

  duree(s?: number | null): string {
    if (s == null) return '—';
    const m = Math.floor(s / 60);
    return m ? `${m} min ${String(Math.round(s % 60)).padStart(2, '0')}` : `${Math.round(s)} s`;
  }
}
