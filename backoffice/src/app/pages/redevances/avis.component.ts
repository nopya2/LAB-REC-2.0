import { Component, OnInit, computed, inject, signal } from '@angular/core';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import { FormsModule } from '@angular/forms';
import { ActivatedRoute } from '@angular/router';
import { ApiService } from '../../core/api.service';
import { AuthService } from '../../core/auth.service';
import { messageErreur } from '../../core/auth.interceptor';
import { MOYENS_PAIEMENT, STATUTS_AVIS, jour, montant, periode } from '../../core/format';
import { jourLocal } from '../../core/fuseau';
import { Avis, Lieu, LigneGeneration, MoyenPaiement, Paiement, StatutAvis } from '../../core/models';
import { DONNEES_DIALOGUE, Dialogue, DialogueRef, EnteteDialogueComponent } from '../../ui/dialogue';
import { Page, PaginationComponent } from '../../ui/pagination.component';
import { Toasts } from '../../ui/toasts';
import { ChoixRechercheComponent, optionsLieux, sourceLieux } from '../../ui/choix-recherche.component';
import { ChargementComponent, MotifDialogComponent, StatutAvisComponent } from './commun';
import { ErreurFormulaireComponent } from '../../ui/erreur-formulaire.component';

// ───────────────────────────────────────────── Paiement

@Component({
  selector: 'lr-paiement-dialog',
  standalone: true,
  imports: [ErreurFormulaireComponent, FormsModule, EnteteDialogueComponent],
  template: `
    <lr-entete-dialogue titre="Enregistrer un paiement" />
    <div class="modal-body">
      <div class="mb-3 p-3 rounded bg-body-tertiary">
        <div class="fw-medium">{{ a.numero }} — {{ a.lieuNom }}</div>
        <div class="text-secondary small">{{ libellePeriode() }} · reste à payer <strong class="text-body">{{ m(a.resteAPayer) }}</strong>
          @if (a.penalites > 0) { (dont {{ m(a.penalites) }} de pénalités) }</div>
      </div>
      <div class="row g-3">
        <div class="col-md-6">
          <label class="form-label required" for="p-montant">Montant ({{ a.devise }})</label>
          <input id="p-montant" type="number" min="1" [max]="a.resteAPayer" step="1" class="form-control" [(ngModel)]="montant" />
          <div class="form-hint"><a href="#" (click)="$event.preventDefault(); montant = a.resteAPayer">Solder : {{ m(a.resteAPayer) }}</a></div>
        </div>
        <div class="col-md-6">
          <label class="form-label required" for="p-date">Date du paiement</label>
          <input id="p-date" type="date" class="form-control" [(ngModel)]="date" [max]="aujourdhui" />
        </div>
        <div class="col-12">
          <label class="form-label required">Moyen de paiement</label>
          <div class="form-selectgroup">
            @for (mo of moyens; track mo[0]) {
              <label class="form-selectgroup-item">
                <input type="radio" name="moyen" class="form-selectgroup-input" [value]="mo[0]" [(ngModel)]="moyen" />
                <span class="form-selectgroup-label"><i class="ti {{ icone(mo[0]) }} me-1"></i>{{ mo[1] }}</span>
              </label>
            }
          </div>
        </div>
        <div class="col-md-6">
          <label class="form-label" for="p-ref">Référence</label>
          <input id="p-ref" class="form-control" [(ngModel)]="reference" [placeholder]="moyen === 'mobile_money' ? 'N° de transaction' : moyen === 'virement' ? 'Réf. du virement' : 'N° de reçu'" />
        </div>
        <div class="col-md-6">
          <label class="form-label" for="p-com">Commentaire</label>
          <textarea id="p-com" class="form-control" rows="2" [(ngModel)]="commentaire" placeholder="Référence du reçu, remarque…"></textarea>
        </div>
      </div>
    </div>
    <lr-erreur-formulaire [message]="erreur()" (fermer)="erreur.set(null)" />
    <div class="modal-footer">
      <button type="button" class="btn me-auto" (click)="ref.fermer()">Annuler</button>
      <button type="button" class="btn btn-primary" [disabled]="!montant || montant <= 0 || !date || enCours()" (click)="enregistrer()">
        @if (enCours()) { <span class="spinner-border spinner-border-sm me-2"></span> }Enregistrer {{ montant ? m(montant) : '' }}
      </button>
    </div>
  `,
})
export class PaiementDialogComponent {
  readonly a = inject(DONNEES_DIALOGUE) as Avis;
  readonly ref = inject(DialogueRef<Avis>);
  private readonly api = inject(ApiService);
  readonly moyens = Object.entries(MOYENS_PAIEMENT) as [MoyenPaiement, string][];
  readonly aujourdhui = jourLocal();
  readonly enCours = signal(false);
  readonly erreur = signal<string | null>(null);
  montant: number | null = this.a.resteAPayer;
  date = this.aujourdhui;
  moyen: MoyenPaiement = 'mobile_money';
  reference = '';
  commentaire = '';
  readonly m = (v: number) => montant(v, this.a.devise);

  libellePeriode(): string {
    return periode(this.a.periodeDebut, this.a.periodicite);
  }

  icone(m: MoyenPaiement): string {
    return { especes: 'ti-cash', mobile_money: 'ti-device-mobile-dollar', virement: 'ti-building-bank' }[m];
  }

  async enregistrer(): Promise<void> {
    this.enCours.set(true);
    this.erreur.set(null);
    try {
      const r = await this.api.post<Avis>(`avis/${this.a.id}/paiements`, { montant: this.montant, date: this.date, moyen: this.moyen, reference: this.reference, commentaire: this.commentaire });
      this.ref.fermer(r);
    } catch (e) {
      this.erreur.set(messageErreur(e));
    } finally {
      this.enCours.set(false);
    }
  }
}

// ───────────────────────────────────────────── Détail d'un avis

@Component({
  selector: 'lr-avis-dialog',
  standalone: true,
  imports: [EnteteDialogueComponent, StatutAvisComponent],
  template: `
    <lr-entete-dialogue [titre]="(a().numero ?? 'Avis à émettre') + ' — ' + a().lieuNom" />
    <div class="modal-body">
      <div class="row g-3 mb-3">
        <div class="col-sm-6">
          <div class="text-secondary small">Période</div>
          <div class="fw-medium">{{ libellePeriode() }}</div>
          <div class="text-secondary small">du {{ j(a().periodeDebut) }} au {{ j(a().periodeFin) }}</div>
        </div>
        <div class="col-sm-6 text-sm-end">
          <lr-statut-avis [statut]="a().statut" />
          <div class="text-secondary small mt-1">
            @if (a().dateEmission) { Émis le {{ j(a().dateEmission) }} · échéance {{ j(a().dateEcheance) }} } @else { Non émis }
          </div>
        </div>
        <div class="col-sm-6">
          <div class="text-secondary small">Barème</div>
          <div>{{ a().baremeVersion.libelle }}</div>
        </div>
        <div class="col-sm-6 text-sm-end">
          <div class="text-secondary small">Diffusions comptées</div>
          <div>{{ a().nbDiffusions }}</div>
        </div>
      </div>
      @if (a().lieuSnapshot.avertissements?.length) {
        <div class="alert alert-warning py-2">@for (w of a().lieuSnapshot.avertissements; track w) { <div>{{ w }}</div> }</div>
      }
      @if (a().motifAnnulation) { <div class="alert alert-danger py-2">Annulé : {{ a().motifAnnulation }}</div> }

      <h4 class="mb-2">Détail du calcul</h4>
      <table class="table table-sm">
        <tbody>
          @for (l of a().detail; track $index) {
            <tr><td>{{ l.libelle }}<div class="text-secondary small">{{ l.detail }}</div></td><td class="text-end text-nowrap">{{ m(l.montant) }}</td></tr>
          }
        </tbody>
        <tfoot><tr class="fw-bold"><td>Redevance</td><td class="text-end text-nowrap">{{ m(a().montantTotal) }}</td></tr></tfoot>
      </table>

      <h4 class="mb-2 mt-4">Paiements</h4>
      <table class="table table-sm table-vcenter">
        <tbody>
          @for (p of a().paiements; track p.id) {
            <tr [class.text-secondary]="p.annule">
              <td class="text-nowrap">{{ j(p.datePaiement) }}</td>
              <td>{{ moyen(p) }}@if (p.reference) { <span class="text-secondary small"> · {{ p.reference }}</span> }
                @if (p.annule) { <div class="small text-danger">Annulé : {{ p.motifAnnulation }}</div> }
                @if (p.reparti) { <span class="badge bg-green-lt ms-1" title="Déjà réparti aux ayants droit">réparti</span> }
              </td>
              <td class="text-end text-nowrap" [class.text-decoration-line-through]="p.annule">{{ m(p.montant) }}</td>
              <td class="text-end" style="width: 2.5rem">
                @if (auth.estAdmin() && !p.annule && !p.reparti) {
                  <button class="btn btn-icon btn-sm btn-ghost-danger" (click)="annulerPaiement(p)" title="Annuler ce paiement" aria-label="Annuler ce paiement"><i class="ti ti-arrow-back-up icon"></i></button>
                }
              </td>
            </tr>
          } @empty {
            <tr><td class="text-secondary">Aucun paiement.</td></tr>
          }
        </tbody>
      </table>
      <div class="row text-end">
        <div class="col">
          @if (a().penalites > 0) { <div class="text-secondary">Pénalités de retard : <span class="text-body">{{ m(a().penalites) }}</span></div> }
          <div class="text-secondary">Payé : <span class="text-body">{{ m(a().montantPaye) }}</span></div>
          <div class="fs-3 fw-bold mt-1">Reste à payer : {{ m(a().resteAPayer) }}</div>
        </div>
      </div>
    </div>
    <div class="modal-footer">
      <button class="btn" (click)="pdf()"><i class="ti ti-file-type-pdf icon"></i>PDF</button>
      @if (encaissable()) {
        <button class="btn btn-primary ms-auto" (click)="payer()"><i class="ti ti-cash icon"></i>Enregistrer un paiement</button>
      } @else {
        <button class="btn ms-auto" (click)="ref.fermer(modifie)">Fermer</button>
      }
    </div>
  `,
})
export class AvisDialogComponent {
  readonly ref = inject(DialogueRef<boolean>);
  readonly auth = inject(AuthService);
  private readonly api = inject(ApiService);
  private readonly dialogue = inject(Dialogue);
  private readonly toasts = inject(Toasts);
  readonly a = signal(inject(DONNEES_DIALOGUE) as Avis);
  modifie = false;
  readonly j = jour;
  readonly m = (v: number) => montant(v, this.a().devise);
  readonly encaissable = computed(() => ['emis', 'paye_partiellement', 'en_retard'].includes(this.a().statut));

  libellePeriode(): string {
    return periode(this.a().periodeDebut, this.a().periodicite);
  }

  moyen(p: Paiement): string {
    return MOYENS_PAIEMENT[p.moyen] ?? p.moyen;
  }

  pdf(): void {
    this.api.ouvrirPdf(`/api/avis/${this.a().id}/pdf`).catch((e) => this.toasts.erreur(e));
  }

  async payer(): Promise<void> {
    const r = await this.dialogue.ouvrir<Avis>(PaiementDialogComponent, this.a(), 'md');
    if (r) {
      this.a.set(r);
      this.modifie = true;
      this.toasts.succes(r.statut === 'paye' ? 'Paiement enregistré : avis soldé.' : 'Paiement enregistré.');
    }
  }

  async annulerPaiement(p: Paiement): Promise<void> {
    const motif = await this.dialogue.ouvrir<string>(MotifDialogComponent, {
      titre: 'Annuler ce paiement ?', message: `${this.m(p.montant)} du ${jour(p.datePaiement)} : le reste à payer de l'avis sera recalculé.`, action: 'Annuler le paiement', exemple: 'Saisie en double, chèque rejeté…',
    }, 'md');
    if (!motif) return;
    try {
      this.a.set(await this.api.post<Avis>(`paiements/${p.id}/annuler`, { motif }));
      this.modifie = true;
      this.toasts.succes('Paiement annulé.');
    } catch (e) {
      this.toasts.erreur(e);
    }
  }
}

// ───────────────────────────────────────────── Génération (admin)

@Component({
  selector: 'lr-generation-dialog',
  standalone: true,
  imports: [ErreurFormulaireComponent, FormsModule, EnteteDialogueComponent],
  template: `
    <lr-entete-dialogue titre="Générer les avis d'un mois clos" />
    <div class="modal-body">
      <p class="text-secondary">Crée les avis des périodes qui se terminent à la fin du mois choisi (mensuelles ; trimestrielles en fin de trimestre ; annuelles en décembre). Les avis déjà émis ne sont jamais recalculés. La génération est aussi lancée automatiquement le 1er de chaque mois.</p>
      <div class="row g-2 align-items-end">
        <div class="col-sm-6">
          <label class="form-label" for="g-mois">Mois clos</label>
          <input id="g-mois" type="month" class="form-control" [(ngModel)]="mois" [max]="moisMax" (ngModelChange)="apercu.set(null)" />
        </div>
        <div class="col-sm-6"><button class="btn w-100" (click)="lancer(true)" [disabled]="!mois || enCours()"><i class="ti ti-eye icon"></i>Aperçu</button></div>
      </div>
      @if (apercu(); as ap) {
        <div class="table-responsive mt-3">
          <table class="table table-sm table-vcenter">
            <thead><tr><th>Lieu</th><th>Période</th><th>Action</th><th class="text-end">Montant</th></tr></thead>
            <tbody>
              @for (l of ap; track l.lieuId) {
                <tr [class.text-secondary]="l.action === 'ignore'">
                  <td>{{ l.lieu }}@if (l.message) { <div class="small text-secondary">{{ l.message }}</div> }</td>
                  <td>{{ l.periode ?? '—' }}</td>
                  <td>{{ actions[l.action] }}</td>
                  <td class="text-end text-nowrap">{{ l.montant !== null ? m(l.montant, l.devise) : '—' }}</td>
                </tr>
              }
            </tbody>
          </table>
        </div>
      }
    </div>
    <lr-erreur-formulaire [message]="erreur()" (fermer)="erreur.set(null)" />
    <div class="modal-footer">
      <button type="button" class="btn me-auto" (click)="ref.fermer()">Fermer</button>
      <button type="button" class="btn btn-primary" [disabled]="!mois || enCours()" (click)="lancer(false)">
        @if (enCours()) { <span class="spinner-border spinner-border-sm me-2"></span> }Générer
      </button>
    </div>
  `,
})
export class GenerationDialogComponent {
  readonly ref = inject(DialogueRef<LigneGeneration[]>);
  private readonly api = inject(ApiService);
  readonly moisMax = this.moisPrecedent();
  mois = this.moisMax;
  readonly apercu = signal<LigneGeneration[] | null>(null);
  readonly enCours = signal(false);
  readonly erreur = signal<string | null>(null);
  readonly actions: Record<string, string> = { cree: 'Création', recalcule: 'Recalcul', ignore: 'Ignoré' };
  readonly m = (v: number, d: string | null) => montant(v, d ?? 'XAF');

  private moisPrecedent(): string {
    const [a, m] = jourLocal().split('-').map(Number);
    return m === 1 ? `${a - 1}-12` : `${a}-${String(m - 1).padStart(2, '0')}`;
  }

  async lancer(simulation: boolean): Promise<void> {
    this.enCours.set(true);
    this.erreur.set(null);
    try {
      const r = await this.api.post<{ lignes: LigneGeneration[] }>('avis/generer', { periode: this.mois, simulation });
      if (simulation) this.apercu.set(r.lignes);
      else this.ref.fermer(r.lignes);
    } catch (e) {
      this.erreur.set(messageErreur(e));
    } finally {
      this.enCours.set(false);
    }
  }
}

// ───────────────────────────────────────────── Liste

/** Avis de redevance : suivi, émission, paiements, PDF et export. */
@Component({
  selector: 'lr-avis',
  standalone: true,
  imports: [FormsModule, PaginationComponent, StatutAvisComponent, ChargementComponent, ChoixRechercheComponent],
  template: `
    <div class="page-header d-print-none">
      <div class="container-xl">
        <div class="row g-2 align-items-center">
          <div class="col">
            <div class="page-pretitle">Redevances</div>
            <h2 class="page-title">Avis & paiements</h2>
          </div>
          <div class="col-auto ms-auto btn-list">
            <button class="btn" (click)="exporter()"><i class="ti ti-file-spreadsheet icon"></i>Export CSV</button>
            @if (auth.estAdmin()) {
              @if (aEmettre().length) {
                <button class="btn btn-outline-primary" (click)="emettreTout()"><i class="ti ti-send icon"></i>Émettre {{ aEmettre().length }} avis</button>
              }
              <button class="btn btn-primary" (click)="generer()"><i class="ti ti-file-plus icon"></i>Générer</button>
            }
          </div>
        </div>
      </div>
    </div>
    <div class="page-body">
      <div class="container-xl">
        <div class="card">
          <div class="card-header">
            <ul class="nav nav-tabs card-header-tabs" role="tablist">
              @for (o of onglets; track o.cle) {
                <li class="nav-item">
                  <a href="#" class="nav-link" [class.active]="statut === o.cle" (click)="$event.preventDefault(); choisirStatut(o.cle)">
                    {{ o.libelle }}@if (o.cle && compteurs()[o.cle]) { <span class="badge ms-2" [class]="o.badge">{{ compteurs()[o.cle] }}</span> }
                  </a>
                </li>
              }
            </ul>
          </div>
          <div class="card-body border-bottom py-3">
            <div class="row g-2">
              <div class="col-md-4">
                <lr-choix-recherche ariaLabel="Lieu" [options]="optionsLieux()" [source]="sourceLieux" tous="Tous les lieux" placeholder="Nom, type ou ville…" [(ngModel)]="lieu" (ngModelChange)="filtrer()" />
              </div>
              <div class="col-md-3"><input class="form-control" placeholder="N° d'avis…" [(ngModel)]="numero" (input)="rechercher()" aria-label="Numéro d'avis" /></div>
              <div class="col-md-5">
                <div class="input-group">
                  <span class="input-group-text">Périodes de</span>
                  <input type="month" class="form-control" [(ngModel)]="du" (change)="filtrer()" aria-label="Du" />
                  <span class="input-group-text">à</span>
                  <input type="month" class="form-control" [(ngModel)]="au" (change)="filtrer()" aria-label="Au" />
                </div>
              </div>
            </div>
          </div>
          <lr-chargement [actif]="chargement()" />
          <div class="table-responsive">
            <table class="table table-vcenter card-table table-hover">
              <thead><tr><th>N°</th><th>Lieu</th><th>Période</th><th>Statut</th><th class="text-end">Montant</th><th class="text-end">Reste</th><th>Échéance</th><th></th></tr></thead>
              <tbody>
                @for (a of avis(); track a.id) {
                  <tr (click)="ouvrir(a)" class="cursor-pointer">
                    <td class="text-nowrap">{{ a.numero ?? '—' }}</td>
                    <td><div class="fw-medium">{{ a.lieuNom }}</div><div class="text-secondary small">{{ a.baremeVersion.libelle }}</div></td>
                    <td class="text-nowrap">{{ libellePeriode(a) }}</td>
                    <td><lr-statut-avis [statut]="a.statut" /></td>
                    <td class="text-end text-nowrap">{{ m(a.montantTotal, a.devise) }}@if (a.penalites > 0) { <div class="small text-danger">+ {{ m(a.penalites, a.devise) }} pén.</div> }</td>
                    <td class="text-end text-nowrap fw-medium">{{ a.statut === 'a_emettre' || a.statut === 'annule' ? '—' : m(a.resteAPayer, a.devise) }}</td>
                    <td class="text-nowrap" [class.text-danger]="a.statut === 'en_retard'">{{ j(a.dateEcheance) }}</td>
                    <td class="actions" (click)="$event.stopPropagation()">
                      <div class="btn-list flex-nowrap justify-content-end">
                        @if (['emis', 'paye_partiellement', 'en_retard'].includes(a.statut)) {
                          <button class="btn btn-icon btn-ghost-primary" (click)="payer(a)" title="Enregistrer un paiement" aria-label="Enregistrer un paiement"><i class="ti ti-cash icon"></i></button>
                        }
                        <button class="btn btn-icon btn-ghost-secondary" (click)="pdf(a)" title="PDF" aria-label="PDF"><i class="ti ti-file-type-pdf icon"></i></button>
                        @if (auth.estAdmin()) {
                          <div class="dropdown">
                            <button class="btn btn-icon btn-ghost-secondary" data-bs-toggle="dropdown" aria-label="Plus d'actions"><i class="ti ti-dots-vertical icon"></i></button>
                            <div class="dropdown-menu dropdown-menu-end">
                              @if (a.statut === 'a_emettre') {
                                <a href="#" class="dropdown-item" (click)="$event.preventDefault(); emettre(a)"><i class="ti ti-send icon dropdown-item-icon"></i>Émettre</a>
                                <a href="#" class="dropdown-item" (click)="$event.preventDefault(); recalculer(a)"><i class="ti ti-refresh icon dropdown-item-icon"></i>Recalculer</a>
                              }
                              @if (a.statut !== 'annule') {
                                <a href="#" class="dropdown-item text-danger" (click)="$event.preventDefault(); annuler(a)"><i class="ti ti-ban icon dropdown-item-icon"></i>Annuler l'avis</a>
                              }
                            </div>
                          </div>
                        }
                      </div>
                    </td>
                  </tr>
                } @empty {
                  @if (!chargement()) {
                    <tr><td colspan="8"><div class="empty py-4"><div class="empty-icon"><i class="ti ti-file-invoice icon"></i></div><p class="empty-title">Aucun avis</p>
                      @if (auth.estAdmin()) { <p class="empty-subtitle text-secondary">Générez les avis d'un mois clos.</p> }</div></td></tr>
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
export class AvisComponent implements OnInit {
  private readonly api = inject(ApiService);
  private readonly dialogue = inject(Dialogue);
  private readonly toasts = inject(Toasts);
  private readonly route = inject(ActivatedRoute);
  readonly auth = inject(AuthService);
  readonly j = jour;
  readonly m = montant;

  readonly onglets: { cle: StatutAvis | null; libelle: string; badge: string }[] = [
    { cle: null, libelle: 'Tous', badge: '' },
    { cle: 'a_emettre', libelle: 'À émettre', badge: 'bg-secondary-lt' },
    { cle: 'emis', libelle: 'Émis', badge: 'bg-primary-lt' },
    { cle: 'paye_partiellement', libelle: 'Partiels', badge: 'bg-orange-lt' },
    { cle: 'en_retard', libelle: 'En retard', badge: 'bg-red-lt' },
    { cle: 'paye', libelle: 'Payés', badge: 'bg-green-lt' },
    { cle: 'annule', libelle: 'Annulés', badge: 'bg-secondary-lt' },
  ];

  readonly avis = signal<Avis[]>([]);
  readonly lieux = signal<Lieu[]>([]);
  readonly optionsLieux = computed(() => optionsLieux(this.lieux()));
  readonly sourceLieux = sourceLieux(inject(ApiService));
  readonly aEmettre = signal<Avis[]>([]);
  readonly compteurs = signal<Partial<Record<StatutAvis, number>>>({});
  readonly total = signal(0);
  readonly chargement = signal(false);
  statut: StatutAvis | null = null;
  lieu: number | null = null;
  numero = '';
  du = '';
  au = '';
  page = 0;
  taille = 20;
  private minuteur?: ReturnType<typeof setTimeout>;

  // Filtres repris de l'adresse (ex. lien d'une notification), y compris quand la page est déjà ouverte.
  private readonly suiviAdresse = this.route.queryParamMap.pipe(takeUntilDestroyed()).subscribe((q) => {
    this.statut = (q.get('statut') as StatutAvis) || null;
    this.lieu = Number(q.get('lieu')) || null;
    this.page = 0;
    this.charger();
  });

  ngOnInit(): void {
    this.api.tout<Lieu>('lieux').then((l) => this.lieux.set(l)).catch(() => undefined);
  }

  libellePeriode(a: Avis): string {
    return periode(a.periodeDebut, a.periodicite);
  }

  choisirStatut(s: StatutAvis | null): void {
    this.statut = s;
    this.filtrer();
  }

  rechercher(): void {
    clearTimeout(this.minuteur);
    this.minuteur = setTimeout(() => this.filtrer(), 300);
  }

  filtrer(): void {
    this.page = 0;
    this.charger();
  }

  paginer(p: Page): void {
    this.page = p.page;
    this.taille = p.taille;
    this.charger();
  }

  private filtres(): Record<string, string | number | null> {
    return {
      lieu: this.lieu, numero: this.numero,
      'periodeDebut[after]': this.du ? `${this.du}-01` : null,
      'periodeDebut[before]': this.au ? `${this.au}-01` : null,
    };
  }

  async charger(): Promise<void> {
    this.chargement.set(true);
    try {
      const f = this.filtres();
      const [p, emettre, ...nombres] = await Promise.all([
        this.api.liste<Avis>('avis', { ...f, statut: this.statut, page: this.page + 1, itemsPerPage: this.taille }),
        this.auth.estAdmin() ? this.api.tout<Avis>('avis', { ...f, statut: 'a_emettre' }) : Promise.resolve([]),
        ...this.onglets.filter((o) => o.cle).map((o) => this.api.liste<Avis>('avis', { ...f, statut: o.cle, itemsPerPage: 1 }).then((r) => [o.cle!, r.total] as const)),
      ]);
      this.avis.set(p.items);
      this.total.set(p.total);
      this.aEmettre.set(emettre);
      this.compteurs.set(Object.fromEntries(nombres as (readonly [StatutAvis, number])[]));
    } catch (e) {
      this.toasts.erreur(e);
    } finally {
      this.chargement.set(false);
    }
  }

  async ouvrir(a: Avis): Promise<void> {
    const complet = await this.api.get<Avis>(`avis/${a.id}`).catch(() => a);
    await this.dialogue.ouvrir<boolean>(AvisDialogComponent, complet, 'lg');
    this.charger();
  }

  async payer(a: Avis): Promise<void> {
    const r = await this.dialogue.ouvrir<Avis>(PaiementDialogComponent, a, 'md');
    if (r) {
      this.toasts.succes(r.statut === 'paye' ? `${r.numero} soldé.` : 'Paiement enregistré.');
      this.charger();
    }
  }

  pdf(a: Avis): void {
    this.api.ouvrirPdf(`/api/avis/${a.id}/pdf`).catch((e) => this.toasts.erreur(e));
  }

  exporter(): void {
    const du = this.du ? `${this.du}-01` : null;
    const au = this.au ? `${this.au}-01` : null;
    this.api.telecharger('/api/export/avis.csv', { du, au, statut: this.statut }, 'labrec-avis.csv').catch((e) => this.toasts.erreur(e));
  }

  async generer(): Promise<void> {
    const r = await this.dialogue.ouvrir<LigneGeneration[]>(GenerationDialogComponent, null, 'lg');
    if (r) {
      const n = r.filter((l) => l.action !== 'ignore').length;
      this.toasts.succes(`${n} avis créé(s) ou recalculé(s). Vérifiez-les puis émettez-les.`);
      this.statut = 'a_emettre';
      this.filtrer();
    }
  }

  async emettre(a: Avis): Promise<void> {
    try {
      const r = await this.api.post<Avis>(`avis/${a.id}/emettre`);
      this.toasts.succes(`Avis ${r.numero} émis.`);
      this.charger();
    } catch (e) {
      this.toasts.erreur(e);
    }
  }

  async emettreTout(): Promise<void> {
    const liste = this.aEmettre();
    const totalXaf = liste.reduce((s, a) => s + a.montantTotal, 0);
    if (!(await this.dialogue.confirmer(`Émettre ${liste.length} avis ?`, `Montant total ${montant(totalXaf)}. Les numéros sont attribués et les échéances fixées ; un avis émis n'est plus recalculé.`, 'Émettre'))) {
      return;
    }
    try {
      const r = await this.api.post<{ emis: { numero: string }[] }>('avis/emettre', { ids: liste.map((a) => a.id) });
      this.toasts.succes(`${r.emis.length} avis émis.`);
      this.charger();
    } catch (e) {
      this.toasts.erreur(e);
    }
  }

  async recalculer(a: Avis): Promise<void> {
    try {
      const r = await this.api.post<Avis>(`avis/${a.id}/recalculer`);
      this.toasts.succes(`Avis recalculé : ${montant(r.montantTotal, r.devise)}.`);
      this.charger();
    } catch (e) {
      this.toasts.erreur(e);
    }
  }

  async annuler(a: Avis): Promise<void> {
    const motif = await this.dialogue.ouvrir<string>(MotifDialogComponent, {
      titre: `Annuler l'avis ${a.numero ?? ''} ?`, message: `${a.lieuNom}, ${this.libellePeriode(a)}. Le numéro reste attribué ; les paiements éventuels doivent d'abord être annulés.`,
      action: 'Annuler l\'avis', exemple: 'Établissement fermé sur la période…',
    }, 'md');
    if (!motif) return;
    try {
      await this.api.post(`avis/${a.id}/annuler`, { motif });
      this.toasts.succes('Avis annulé.');
      this.charger();
    } catch (e) {
      this.toasts.erreur(e);
    }
  }
}

