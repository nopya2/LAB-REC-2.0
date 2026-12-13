import { Component, OnInit, computed, inject, signal } from '@angular/core';
import { NgTemplateOutlet } from '@angular/common';
import { FormsModule } from '@angular/forms';
import { RouterLink } from '@angular/router';
import { Barre, BarresComponent } from '../../charts/barres.component';
import { ApiService } from '../../core/api.service';
import { STATUTS_AVIS, chiffre, moisLibelle, montant } from '../../core/format';
import { GroupeSynthese, StatutAvis, Synthese, TYPES_LIEU } from '../../core/models';
import { Toasts } from '../../ui/toasts';
import { ChargementComponent } from './commun';

interface Tuile {
  libelle: string;
  valeur: string;
  detail: string;
  icone: string;
  couleur: string;
  lien?: { route: string; statut?: StatutAvis };
}

/**
 * Tableau de bord financier : dû, encaissé, reste et retard ; recouvrement par mois, zone et type d'établissement ;
 * montants à reverser aux ayants droit. Les montants « dus » sont ceux des avis émis (pénalités comprises).
 */
@Component({
  selector: 'lr-synthese',
  standalone: true,
  imports: [FormsModule, NgTemplateOutlet, RouterLink, BarresComponent, ChargementComponent],
  template: `
    <div class="page-header d-print-none">
      <div class="container-xl">
        <div class="row g-2 align-items-center">
          <div class="col">
            <div class="page-pretitle">Redevances</div>
            <h2 class="page-title">Synthèse financière</h2>
          </div>
          <div class="col-auto ms-auto btn-list">
            <button class="btn" (click)="exporter('csv')"><i class="ti ti-file-spreadsheet icon"></i>Avis (CSV)</button>
            <button class="btn" (click)="exporter('pdf')"><i class="ti ti-file-type-pdf icon"></i>Synthèse (PDF)</button>
          </div>
        </div>
      </div>
    </div>
    <div class="page-body">
      <div class="container-xl">
        <div class="card mb-3">
          <div class="card-body py-3">
            <div class="row g-2 align-items-center">
              <div class="col-auto text-secondary">Périodes facturées</div>
              <div class="col-auto">
                <div class="btn-group" role="group" aria-label="Période">
                  @for (r of raccourcis; track r[0]) {
                    <button type="button" class="btn" [class.active]="raccourci === r[0]" (click)="choisir(r[0])">{{ r[1] }}</button>
                  }
                </div>
              </div>
              <div class="col-auto">
                <div class="input-group">
                  <span class="input-group-text">de</span>
                  <input type="month" class="form-control" [(ngModel)]="du" (change)="raccourci = null; charger()" aria-label="Du" />
                  <span class="input-group-text">à</span>
                  <input type="month" class="form-control" [(ngModel)]="au" (change)="raccourci = null; charger()" aria-label="Au" />
                </div>
              </div>
            </div>
          </div>
          <lr-chargement [actif]="chargement()" />
        </div>

        <div class="row row-deck row-cards mb-3">
          @for (t of tuiles(); track t.libelle) {
            <div class="col-sm-6 col-lg">
              <div class="card card-sm">
                <div class="card-body">
                  <div class="row align-items-center">
                    <div class="col-auto"><span class="avatar {{ t.couleur }}"><i class="ti {{ t.icone }} icon"></i></span></div>
                    <div class="col">
                      <div class="h2 mb-0 font-weight-medium text-nowrap">{{ t.valeur }}</div>
                      <div class="text-secondary">{{ t.libelle }}</div>
                      @if (t.lien) {
                        <a class="small" [routerLink]="t.lien.route" [queryParams]="t.lien.statut ? { statut: t.lien.statut } : {}">{{ t.detail }}</a>
                      } @else { <div class="small text-secondary">{{ t.detail }}</div> }
                    </div>
                  </div>
                </div>
              </div>
            </div>
          }
        </div>

        <div class="row row-cards">
          <div class="col-12">
            <div class="card">
              <div class="card-header">
                <h3 class="card-title">Recouvrement par mois de période</h3>
                <div class="card-actions text-secondary small">barre : part encaissée du montant dû</div>
              </div>
              <ng-container *ngTemplateOutlet="tableau; context: { $implicit: s()?.parMois ?? [], libelle: libelleMois, entete: 'Mois' }" />
            </div>
          </div>
          <div class="col-lg-6">
            <div class="card">
              <div class="card-header"><h3 class="card-title">Par zone</h3></div>
              <ng-container *ngTemplateOutlet="tableau; context: { $implicit: s()?.parZone ?? [], libelle: identite, entete: 'Zone' }" />
            </div>
          </div>
          <div class="col-lg-6">
            <div class="card">
              <div class="card-header"><h3 class="card-title">Par type d'établissement</h3></div>
              <ng-container *ngTemplateOutlet="tableau; context: { $implicit: s()?.parType ?? [], libelle: libelleType, entete: 'Type' }" />
            </div>
          </div>
          <div class="col-lg-7">
            <div class="card">
              <div class="card-header">
                <div>
                  <h3 class="card-title">À reverser aux ayants droit</h3>
                  <p class="card-subtitle">Répartitions validées, nets des frais de gestion.</p>
                </div>
                <div class="card-actions"><a routerLink="/redevances/repartitions" class="btn btn-sm">Répartitions</a></div>
              </div>
              <div class="card-body">
                <lr-barres [items]="reversements()" unite="XAF" vide="Aucune répartition validée." />
                @if ((s()?.reversements?.attente ?? 0) > 0) {
                  <div class="text-secondary small mt-2"><i class="ti ti-hourglass me-1"></i>Compte d'attente : {{ m(s()!.reversements.attente) }} (clés incomplètes ou diffusions inconnues).</div>
                }
              </div>
            </div>
          </div>
          <div class="col-lg-5">
            <div class="card">
              <div class="card-header"><h3 class="card-title">Avis par statut</h3></div>
              <table class="table card-table table-vcenter">
                <tbody>
                  @for (st of statuts; track st[0]) {
                    <tr>
                      <td><a [routerLink]="'/redevances/avis'" [queryParams]="{ statut: st[0] }" class="badge {{ st[1].classe }}"><i class="ti {{ st[1].icone }} me-1"></i>{{ st[1].libelle }}</a></td>
                      <td class="text-end">{{ s()?.parStatut?.[st[0]]?.nombre ?? 0 }}</td>
                      <td class="text-end text-nowrap">{{ m(s()?.parStatut?.[st[0]]?.montant ?? 0) }}</td>
                    </tr>
                  }
                </tbody>
              </table>
            </div>
          </div>
        </div>
      </div>
    </div>

    <ng-template #tableau let-lignes let-libelle="libelle" let-entete="entete">
      <div class="table-responsive">
        <table class="table card-table table-vcenter">
          <thead><tr><th>{{ entete }}</th><th class="text-end">Avis</th><th class="text-end">Dû</th><th class="text-end">Encaissé</th><th style="width: 22%">Recouvrement</th><th class="text-end">Reste</th><th class="text-end">Dont retard</th></tr></thead>
          <tbody>
            @for (l of lignes; track l.cle) {
              <tr>
                <td class="text-nowrap">{{ libelle(l.cle) }}</td>
                <td class="text-end">{{ l.avis }}</td>
                <td class="text-end text-nowrap">{{ c(l.du) }}</td>
                <td class="text-end text-nowrap">{{ c(l.encaisse) }}</td>
                <td>
                  <div class="d-flex align-items-center gap-2" [title]="taux(l) + ' % encaissé'">
                    <div class="progress progress-sm flex-fill"><div class="progress-bar" [style.width.%]="taux(l)" style="background: var(--lr-barre)"></div></div>
                    <span class="small text-secondary lr-taux">{{ taux(l) }} %</span>
                  </div>
                </td>
                <td class="text-end text-nowrap">{{ c(l.reste) }}</td>
                <td class="text-end text-nowrap" [class.text-danger]="l.retard > 0">{{ l.retard > 0 ? c(l.retard) : '—' }}</td>
              </tr>
            } @empty {
              <tr><td colspan="7" class="text-secondary">Aucun avis émis sur la période.</td></tr>
            }
          </tbody>
        </table>
      </div>
    </ng-template>
  `,
  styles: `.lr-taux { width: 2.8rem; text-align: right; font-variant-numeric: tabular-nums; }`,
})
export class SyntheseComponent implements OnInit {
  private readonly api = inject(ApiService);
  private readonly toasts = inject(Toasts);
  readonly statuts = Object.entries(STATUTS_AVIS) as [StatutAvis, (typeof STATUTS_AVIS)[StatutAvis]][];
  readonly raccourcis: [string, string][] = [['annee', 'Cette année'], ['12', '12 derniers mois'], ['tout', 'Tout']];
  readonly s = signal<Synthese | null>(null);
  readonly chargement = signal(false);
  raccourci: string | null = 'annee';
  du = '';
  au = '';
  readonly m = (v: number) => montant(v, this.s()?.devise ?? 'XAF');
  readonly c = chiffre;
  readonly libelleMois = moisLibelle;
  readonly identite = (v: string) => v;
  readonly libelleType = (v: string) => TYPES_LIEU[v] ?? v;

  readonly tuiles = computed<Tuile[]>(() => {
    const k = this.s()?.kpis;
    if (!k) return [];
    return [
      { libelle: 'Dû (avis émis)', valeur: this.m(k.du), detail: `${k.nbEmis} avis · dont ${this.m(k.penalites)} de pénalités`, icone: 'ti-file-invoice', couleur: 'bg-primary-lt' },
      { libelle: 'Encaissé', valeur: this.m(k.encaisse), detail: k.tauxRecouvrement !== null ? `${k.tauxRecouvrement.toLocaleString('fr-FR')} % du dû` : '—', icone: 'ti-cash', couleur: 'bg-green-lt' },
      { libelle: 'Reste à encaisser', valeur: this.m(k.reste), detail: 'Voir les avis émis', icone: 'ti-hourglass', couleur: 'bg-orange-lt', lien: { route: '/redevances/avis', statut: 'emis' } },
      { libelle: 'En retard', valeur: this.m(k.retard), detail: `${k.nbRetard} avis en retard`, icone: 'ti-alert-triangle', couleur: 'bg-red-lt', lien: { route: '/redevances/avis', statut: 'en_retard' } },
      { libelle: 'À émettre', valeur: this.m(k.aEmettre), detail: `${k.nbAEmettre} avis à vérifier`, icone: 'ti-file-pencil', couleur: 'bg-secondary-lt', lien: { route: '/redevances/avis', statut: 'a_emettre' } },
    ];
  });

  readonly reversements = computed<Barre[]>(() =>
    (this.s()?.reversements.beneficiaires ?? []).slice(0, 12).map((b) => ({
      libelle: b.nom, sous: b.nature === 'societe' ? 'Société' : 'Personne', valeur: b.montant,
      detail: `${b.oeuvres} œuvre(s)${b.numeroMobileMoney ? ' · mobile money ' + b.numeroMobileMoney : ''}`,
    })),
  );

  ngOnInit(): void {
    this.choisir('annee');
  }

  taux(l: GroupeSynthese): number {
    return l.du > 0 ? Math.round((l.encaisse / l.du) * 100) : 0;
  }

  choisir(r: string): void {
    this.raccourci = r;
    const auj = new Date();
    const a = auj.getFullYear();
    const mo = auj.getMonth() + 1;
    const fmt = (y: number, m: number) => `${y}-${String(m).padStart(2, '0')}`;
    if (r === 'annee') [this.du, this.au] = [fmt(a, 1), fmt(a, 12)];
    else if (r === '12') [this.du, this.au] = [mo === 12 ? fmt(a, 1) : fmt(a - 1, mo + 1), fmt(a, mo)];
    else [this.du, this.au] = ['', ''];
    this.charger();
  }

  private bornes(): Record<string, string | null> {
    return { du: this.du ? `${this.du}-01` : null, au: this.au ? `${this.au}-01` : null };
  }

  async charger(): Promise<void> {
    this.chargement.set(true);
    try {
      this.s.set(await this.api.get<Synthese>('redevances/synthese', this.bornes()));
    } catch (e) {
      this.toasts.erreur(e);
    } finally {
      this.chargement.set(false);
    }
  }

  exporter(format: 'csv' | 'pdf'): void {
    const chemin = format === 'csv' ? '/api/export/avis.csv' : '/api/export/redevances.pdf';
    this.api.telecharger(chemin, this.bornes(), `labrec-redevances.${format}`).catch((e) => this.toasts.erreur(e));
  }
}
