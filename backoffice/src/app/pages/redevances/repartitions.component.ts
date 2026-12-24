import { Component, OnInit, computed, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { ApiService } from '../../core/api.service';
import { AuthService } from '../../core/auth.service';
import { messageErreur } from '../../core/auth.interceptor';
import { jour, montant } from '../../core/format';
import { jourLocal } from '../../core/fuseau';
import { Beneficiaires, LigneRepartition, ROLES_AYANT_DROIT, Repartition } from '../../core/models';
import { Dialogue, DialogueRef, EnteteDialogueComponent } from '../../ui/dialogue';
import { Toasts } from '../../ui/toasts';
import { ChargementComponent } from './commun';
import { ErreurFormulaireComponent } from '../../ui/erreur-formulaire.component';

const ORIGINES: Record<LigneRepartition['origine'], string> = { lieu: 'Diffusions du lieu', pot_commun: 'Pot commun', reprise: 'Reprise d\'attente' };

@Component({
  selector: 'lr-repartition-dialog',
  standalone: true,
  imports: [ErreurFormulaireComponent, FormsModule, EnteteDialogueComponent],
  template: `
    <lr-entete-dialogue titre="Nouvelle répartition" />
    <div class="modal-body">
      <p class="text-secondary">Répartit les paiements <strong>encaissés</strong> entre ces deux dates et pas encore répartis. La répartition reste un brouillon modifiable jusqu'à sa validation.</p>
      <div class="row g-3">
        <div class="col-6"><label class="form-label" for="r-du">Encaissés du</label><input id="r-du" type="date" class="form-control" [(ngModel)]="du" /></div>
        <div class="col-6"><label class="form-label" for="r-au">au</label><input id="r-au" type="date" class="form-control" [(ngModel)]="au" [max]="aujourdhui" /></div>
      </div>
    </div>
    <lr-erreur-formulaire [message]="erreur()" (fermer)="erreur.set(null)" />
    <div class="modal-footer">
      <button class="btn me-auto" (click)="ref.fermer()">Annuler</button>
      <button class="btn btn-primary" [disabled]="!du || !au || enCours()" (click)="creer()">Calculer</button>
    </div>
  `,
})
export class RepartitionDialogComponent {
  readonly ref = inject(DialogueRef<Repartition>);
  private readonly api = inject(ApiService);
  readonly aujourdhui = jourLocal();
  du = `${this.aujourdhui.slice(0, 7)}-01`;
  au = this.aujourdhui;
  readonly enCours = signal(false);
  readonly erreur = signal<string | null>(null);

  async creer(): Promise<void> {
    this.enCours.set(true);
    this.erreur.set(null);
    try {
      this.ref.fermer(await this.api.post<Repartition>('repartitions', { du: this.du, au: this.au }));
    } catch (e) {
      this.erreur.set(messageErreur(e));
    } finally {
      this.enCours.set(false);
    }
  }
}

/** Répartitions des encaissements aux ayants droit : liste à gauche, détail (bénéficiaires, lignes) à droite. */
@Component({
  selector: 'lr-repartitions',
  standalone: true,
  imports: [FormsModule, ChargementComponent],
  template: `
    <div class="page-header d-print-none">
      <div class="container-xl">
        <div class="row g-2 align-items-center">
          <div class="col">
            <div class="page-pretitle">Redevances</div>
            <h2 class="page-title">Répartitions aux ayants droit</h2>
          </div>
          @if (auth.estAdmin()) {
            <div class="col-auto ms-auto"><button class="btn btn-primary" (click)="nouvelle()"><i class="ti ti-plus icon"></i>Nouvelle répartition</button></div>
          }
        </div>
      </div>
    </div>
    <div class="page-body">
      <div class="container-xl">
        <div class="row g-3">
          <div class="col-lg-4">
            <div class="card">
              <lr-chargement [actif]="chargement()" />
              <div class="list-group list-group-flush">
                @for (r of liste(); track r.id) {
                  <a href="#" class="list-group-item list-group-item-action" [class.active]="r.id === courante()?.id" (click)="$event.preventDefault(); choisir(r)">
                    <div class="d-flex align-items-center">
                      <div>
                        <div class="fw-medium">Encaissements du {{ j(r.encaisseDu) }} au {{ j(r.encaisseAu) }}</div>
                        <div class="text-secondary small">{{ r.nbPaiements }} paiement(s) · net {{ m(r.montantNet) }}</div>
                      </div>
                      @if (r.statut === 'validee') { <span class="badge bg-green-lt ms-auto"><i class="ti ti-lock me-1"></i>Validée</span> }
                      @else { <span class="badge bg-orange-lt ms-auto">Brouillon</span> }
                    </div>
                  </a>
                } @empty {
                  <div class="empty py-4"><div class="empty-icon"><i class="ti ti-arrows-split-2 icon"></i></div><p class="empty-title">Aucune répartition</p></div>
                }
              </div>
            </div>
          </div>

          <div class="col-lg-8">
            @if (courante(); as r) {
              <div class="card mb-3">
                <div class="card-header">
                  <div>
                    <h3 class="card-title">Encaissements du {{ j(r.encaisseDu) }} au {{ j(r.encaisseAu) }}</h3>
                    <p class="card-subtitle">
                      @if (r.statut === 'validee') { Validée le {{ j(r.valideeLe) }} — les paiements sont marqués répartis. }
                      @else { Brouillon calculé par {{ r.creePar ?? 'le système' }} : recalculable jusqu'à validation. }
                    </p>
                  </div>
                  <div class="card-actions btn-list">
                    <button class="btn btn-sm" (click)="exporter(r)"><i class="ti ti-file-spreadsheet icon"></i>Reversements CSV</button>
                    @if (auth.estAdmin() && r.statut === 'brouillon') {
                      <button class="btn btn-sm" (click)="action(r, 'recalculer')"><i class="ti ti-refresh icon"></i>Recalculer</button>
                      <button class="btn btn-sm btn-ghost-danger" (click)="supprimer(r)"><i class="ti ti-trash icon"></i></button>
                      <button class="btn btn-sm btn-primary" (click)="valider(r)" [disabled]="r.nbPaiements === 0"><i class="ti ti-check icon"></i>Valider</button>
                    }
                  </div>
                </div>
                <div class="card-body">
                  <div class="datagrid">
                    <div class="datagrid-item"><div class="datagrid-title">Encaissé</div><div class="datagrid-content">{{ m(r.montantCollecte) }}</div></div>
                    <div class="datagrid-item"><div class="datagrid-title">Frais de gestion ({{ r.fraisGestionPct }} %)</div><div class="datagrid-content">− {{ m(r.fraisGestion) }}</div></div>
                    <div class="datagrid-item"><div class="datagrid-title">Net à répartir</div><div class="datagrid-content fw-bold">{{ m(r.montantNet) }}</div></div>
                    <div class="datagrid-item"><div class="datagrid-title">Mis en attente</div><div class="datagrid-content">{{ m(r.montantAttente) }}</div></div>
                    @if (r.repriseAttente > 0) {
                      <div class="datagrid-item"><div class="datagrid-title">Repris de l'attente</div><div class="datagrid-content text-green">+ {{ m(r.repriseAttente) }}</div></div>
                    }
                  </div>
                </div>
              </div>

              <div class="card mb-3">
                <div class="card-header"><h3 class="card-title">Par ayant droit</h3></div>
                <div class="table-responsive">
                  <table class="table card-table table-vcenter">
                    <thead><tr><th>Ayant droit</th><th>Mobile money</th><th class="text-end">Œuvres</th><th class="text-end">Montant</th></tr></thead>
                    <tbody>
                      @for (b of benef()?.beneficiaires ?? []; track b.ayantDroitId) {
                        <tr><td>{{ b.nom }}</td><td class="text-secondary">{{ b.numeroMobileMoney ?? '—' }}</td><td class="text-end">{{ b.oeuvres }}</td><td class="text-end text-nowrap fw-medium">{{ m(b.montant) }}</td></tr>
                      } @empty { <tr><td colspan="4" class="text-secondary">Aucun bénéficiaire.</td></tr> }
                    </tbody>
                    @if (benef(); as bn) {
                      <tfoot>
                        @if (bn.attente !== 0) { <tr class="text-secondary"><td colspan="3"><i class="ti ti-hourglass me-1"></i>Compte d'attente</td><td class="text-end text-nowrap">{{ m(bn.attente) }}</td></tr> }
                        <tr class="fw-bold"><td colspan="3">Total</td><td class="text-end text-nowrap">{{ m(totalBenef()) }}</td></tr>
                      </tfoot>
                    }
                  </table>
                </div>
              </div>

              <div class="card">
                <div class="card-header">
                  <h3 class="card-title">Détail ligne par ligne</h3>
                  <div class="card-actions"><input class="form-control form-control-sm" placeholder="Filtrer…" [(ngModel)]="filtre" aria-label="Filtrer les lignes" /></div>
                </div>
                <div class="table-responsive lr-lignes">
                  <table class="table card-table table-sm table-vcenter">
                    <thead class="sticky-top"><tr><th>Ayant droit</th><th>Rôle</th><th>Œuvre</th><th>Avis / lieu</th><th>Origine</th><th class="text-end">Clé</th><th class="text-end">Montant</th></tr></thead>
                    <tbody>
                      @for (l of lignesFiltrees(); track $index) {
                        <tr [class.text-secondary]="!l.ayantDroit">
                          <td>{{ l.ayantDroit ?? 'Compte d\\'attente' }}</td>
                          <td>{{ l.role ? roles[l.role] : '—' }}</td>
                          <td class="text-truncate" style="max-width: 14rem">{{ l.oeuvre ?? '—' }}</td>
                          <td class="small">{{ l.numeroAvis ?? '' }}<div class="text-secondary">{{ l.lieu ?? '' }}</div></td>
                          <td class="small">{{ origines[l.origine] }}@if (l.nbDiffusions) { · {{ l.nbDiffusions }} diff. }</td>
                          <td class="text-end">{{ l.part !== null ? l.part + ' %' : '—' }}</td>
                          <td class="text-end text-nowrap" [class.text-danger]="l.montant < 0">{{ m(l.montant) }}</td>
                        </tr>
                      }
                    </tbody>
                  </table>
                </div>
              </div>
            } @else {
              <div class="card"><div class="card-body"><div class="empty py-5"><div class="empty-icon"><i class="ti ti-arrows-split-2 icon"></i></div>
                <p class="empty-title">Choisissez une répartition</p>
                <p class="empty-subtitle text-secondary">L'argent encaissé (et non l'argent dû) est réparti, déduction faite des frais de gestion, au prorata des diffusions puis selon les clés de chaque œuvre.</p></div></div></div>
            }
          </div>
        </div>
      </div>
    </div>
  `,
  styles: `.lr-lignes { max-height: 32rem; } .lr-lignes thead th { background: var(--tblr-bg-surface); }`,
})
export class RepartitionsComponent implements OnInit {
  private readonly api = inject(ApiService);
  private readonly dialogue = inject(Dialogue);
  private readonly toasts = inject(Toasts);
  readonly auth = inject(AuthService);
  readonly roles = ROLES_AYANT_DROIT;
  readonly origines = ORIGINES;
  readonly liste = signal<Repartition[]>([]);
  readonly courante = signal<Repartition | null>(null);
  readonly benef = signal<Beneficiaires | null>(null);
  readonly lignes = signal<LigneRepartition[]>([]);
  readonly chargement = signal(false);
  filtre = '';
  readonly j = jour;
  readonly m = (v: number) => montant(v, this.courante()?.devise ?? 'XAF');
  readonly totalBenef = computed(() => (this.benef()?.beneficiaires ?? []).reduce((s, b) => s + b.montant, 0) + (this.benef()?.attente ?? 0));

  ngOnInit(): void {
    this.charger();
  }

  lignesFiltrees(): LigneRepartition[] {
    const q = this.filtre.trim().toLowerCase();
    return q ? this.lignes().filter((l) => `${l.ayantDroit ?? 'attente'} ${l.oeuvre ?? ''} ${l.lieu ?? ''} ${l.numeroAvis ?? ''}`.toLowerCase().includes(q)) : this.lignes();
  }

  async charger(selection?: number): Promise<void> {
    this.chargement.set(true);
    try {
      const l = await this.api.tout<Repartition>('repartitions');
      this.liste.set(l);
      const choix = l.find((r) => r.id === (selection ?? this.courante()?.id)) ?? l[0];
      if (choix) await this.choisir(choix);
      else this.courante.set(null);
    } catch (e) {
      this.toasts.erreur(e);
    } finally {
      this.chargement.set(false);
    }
  }

  async choisir(r: Repartition): Promise<void> {
    this.courante.set(r);
    try {
      const [b, l] = await Promise.all([this.api.get<Beneficiaires>(`repartitions/${r.id}/beneficiaires`), this.api.get<LigneRepartition[]>(`repartitions/${r.id}/lignes`)]);
      this.benef.set(b);
      this.lignes.set(l);
    } catch (e) {
      this.toasts.erreur(e);
    }
  }

  async nouvelle(): Promise<void> {
    const r = await this.dialogue.ouvrir<Repartition>(RepartitionDialogComponent, null, 'md');
    if (r) {
      this.toasts.succes(r.nbPaiements ? `Brouillon calculé : ${r.nbPaiements} paiement(s), net ${montant(r.montantNet, r.devise)}.` : 'Aucun paiement à répartir sur ces dates.');
      this.charger(r.id);
    }
  }

  async action(r: Repartition, quoi: 'recalculer'): Promise<void> {
    try {
      await this.api.post(`repartitions/${r.id}/${quoi}`);
      this.toasts.succes('Répartition recalculée.');
      this.charger(r.id);
    } catch (e) {
      this.toasts.erreur(e);
    }
  }

  async valider(r: Repartition): Promise<void> {
    if (!(await this.dialogue.confirmer('Valider cette répartition ?', `${r.nbPaiements} paiement(s), net ${this.m(r.montantNet)}. Les paiements seront marqués répartis : ils ne pourront plus être annulés ni redistribués.`, 'Valider'))) {
      return;
    }
    try {
      await this.api.post(`repartitions/${r.id}/valider`);
      this.toasts.succes('Répartition validée.');
      this.charger(r.id);
    } catch (e) {
      this.toasts.erreur(e);
    }
  }

  async supprimer(r: Repartition): Promise<void> {
    if (!(await this.dialogue.confirmer('Supprimer ce brouillon ?', 'Les paiements restent à répartir.'))) return;
    try {
      await this.api.supprimer('repartitions', r.id);
      this.courante.set(null);
      this.charger();
    } catch (e) {
      this.toasts.erreur(e);
    }
  }

  exporter(r: Repartition): void {
    this.api.telecharger(`/api/export/repartitions/${r.id}/reversements.csv`, {}, `labrec-reversements-${r.id}.csv`).catch((e) => this.toasts.erreur(e));
  }
}
