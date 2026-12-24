import { Component, DestroyRef, OnDestroy, OnInit, computed, inject, signal } from '@angular/core';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import { DatePipe } from '@angular/common';
import { FormsModule } from '@angular/forms';
import { RouterLink } from '@angular/router';
import { ApiService, iri } from '../core/api.service';
import { AuthService } from '../core/auth.service';
import { messageErreur } from '../core/auth.interceptor';
import { Appareil, Enrolement, EvenementAppareil, Lieu } from '../core/models';
import { DECALAGE_FUSEAU } from '../core/fuseau';
import { TempsReelService } from '../core/temps-reel.service';
import { DONNEES_DIALOGUE, Dialogue, DialogueRef, EnteteDialogueComponent } from '../ui/dialogue';
import { Toasts } from '../ui/toasts';
import { ChoixRechercheComponent, Option, optionsDe, optionsLieux, sourceLieux } from '../ui/choix-recherche.component';
import { ErreurFormulaireComponent } from '../ui/erreur-formulaire.component';

@Component({
  selector: 'lr-appareil-dialog',
  standalone: true,
  imports: [ErreurFormulaireComponent, FormsModule, EnteteDialogueComponent, ChoixRechercheComponent],
  template: `
    <lr-entete-dialogue [titre]="'Appareil ' + (data.appareil.nom ?? data.appareil.modele ?? data.appareil.identifiant.slice(0, 8))" />
    <div class="modal-body">
      <div class="mb-3">
        <label class="form-label" for="a-nom">Nom</label>
        <input id="a-nom" class="form-control" [(ngModel)]="nom" placeholder="ex. Téléphone 3 — équipe Louis" />
      </div>
      <div class="mb-3">
        <label class="form-label" for="a-lieu">Lieu affecté</label>
        <lr-choix-recherche inputId="a-lieu" [options]="optionsLieux" [source]="sourceLieux" tous="Aucun" placeholder="Nom, type ou ville…" [(ngModel)]="lieuId" />
        <div class="form-hint">Un téléphone enrôlé reste attaché à ce lieu et l'apprend dans la minute ; un téléphone connecté par un agent suit le lieu choisi dans l'appli.</div>
      </div>
      <label class="form-check form-switch">
        <input class="form-check-input" type="checkbox" [(ngModel)]="actif" />
        <span class="form-check-label">Autorisé — désactivé, ses envois sont refusés</span>
      </label>
    </div>
    <lr-erreur-formulaire [message]="erreur()" (fermer)="erreur.set(null)" />
    <div class="modal-footer">
      <button type="button" class="btn me-auto" (click)="ref.fermer()">Annuler</button>
      <button type="button" class="btn btn-primary" (click)="enregistrer()">Enregistrer</button>
    </div>
  `,
})
export class AppareilDialogComponent {
  readonly data = inject(DONNEES_DIALOGUE) as { appareil: Appareil; lieux: Lieu[] };
  readonly optionsLieux = optionsLieux(this.data.lieux);
  readonly sourceLieux = sourceLieux(inject(ApiService));
  readonly ref = inject(DialogueRef<boolean>);
  private readonly api = inject(ApiService);
  readonly erreur = signal<string | null>(null);
  nom = this.data.appareil.nom ?? '';
  lieuId: number | null = this.data.appareil.lieu?.id ?? null;
  actif = this.data.appareil.actif;

  async enregistrer(): Promise<void> {
    try {
      await this.api.modifier('appareils', this.data.appareil.id, { nom: this.nom || null, lieu: iri('lieux', this.lieuId), actif: this.actif });
      this.ref.fermer(true);
    } catch (e) {
      this.erreur.set(messageErreur(e));
    }
  }
}

@Component({
  selector: 'lr-enrolement-dialog',
  standalone: true,
  imports: [ErreurFormulaireComponent, FormsModule, DatePipe, EnteteDialogueComponent, ChoixRechercheComponent],
  template: `
    <lr-entete-dialogue titre="Enrôler un téléphone" />
    <div class="modal-body">
      @if (cree(); as e) {
        <p class="text-secondary">Sur le téléphone, touchez <strong>« Enrôler ce téléphone »</strong> sur l'écran de connexion et saisissez :</p>
        <div class="d-flex align-items-center justify-content-center gap-3 my-3">
          <span class="lr-code-enrolement" aria-label="Code d'enrôlement">{{ e.code }}</span>
          <button type="button" class="btn btn-icon" (click)="copier(e.code)" title="Copier le code" aria-label="Copier le code"><i class="ti icon" [class.ti-copy]="!copie()" [class.ti-check]="copie()"></i></button>
        </div>
        <ul class="text-secondary small mb-0">
          <li>Usage unique, valable jusqu'au {{ e.expireLe | date: 'dd/MM/yyyy à HH:mm' : fuseau }}.</li>
          @if (e.nom) { <li>Le téléphone s'appellera « {{ e.nom }} ».</li> }
          @if (e.lieu) { <li>Il sera affecté à « {{ e.lieu.nom }} » et n'aura pas à choisir de lieu.</li> }
          <li>Avec un MDM, poussez plutôt ce code dans la configuration gérée (clé <code>codeEnrolement</code>).</li>
        </ul>
      } @else {
        <p class="text-secondary">
          Le téléphone obtient son propre jeton, sans compte agent. Vous pourrez le révoquer à tout moment depuis cette page.
        </p>
        <div class="mb-3">
          <label class="form-label" for="e-nom">Nom du téléphone</label>
          <input id="e-nom" class="form-control" [(ngModel)]="nom" placeholder="ex. Téléphone 12 — Akanda" maxlength="120" />
        </div>
        <div class="mb-3">
          <label class="form-label" for="e-lieu">Lieu d'installation</label>
          <lr-choix-recherche inputId="e-lieu" [options]="optionsLieux" [source]="sourceLieux" tous="Choisi sur le téléphone" placeholder="Nom, type ou ville…" [(ngModel)]="lieuId" />
        </div>
        <div>
          <label class="form-label" for="e-duree">Validité du code</label>
          <lr-choix-recherche inputId="e-duree" [options]="optionsDurees" [vide]="false" [(ngModel)]="duree" />
        </div>
      }
    </div>
    <lr-erreur-formulaire [message]="erreur()" (fermer)="erreur.set(null)" />
    <div class="modal-footer">
      @if (cree()) {
        <button type="button" class="btn btn-primary ms-auto" (click)="ref.fermer(true)">Terminé</button>
      } @else {
        <button type="button" class="btn me-auto" (click)="ref.fermer()">Annuler</button>
        <button type="button" class="btn btn-primary" (click)="creer()" [disabled]="enCours()"><i class="ti ti-key icon"></i>Créer le code</button>
      }
    </div>
  `,
  styles: `.lr-code-enrolement { font: 600 2rem/1 ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; letter-spacing: .12em; padding: .6rem 1rem; border: 1px dashed var(--tblr-border-color); border-radius: var(--tblr-border-radius); }`,
})
export class EnrolementDialogComponent {
  readonly data = inject(DONNEES_DIALOGUE) as { lieux: Lieu[] };
  readonly optionsLieux = optionsLieux(this.data.lieux);
  readonly sourceLieux = sourceLieux(inject(ApiService));
  readonly ref = inject(DialogueRef<boolean>);
  private readonly api = inject(ApiService);
  readonly fuseau = DECALAGE_FUSEAU;
  readonly cree = signal<Enrolement | null>(null);
  readonly erreur = signal<string | null>(null);
  readonly enCours = signal(false);
  readonly copie = signal(false);
  nom = '';
  lieuId: number | null = null;
  duree = 24;
  readonly optionsDurees = optionsDe([[1, '1 heure'], [24, '24 heures'], [168, '7 jours'], [720, '30 jours']]);

  async creer(): Promise<void> {
    this.enCours.set(true);
    try {
      this.cree.set(await this.api.creerEnrolement({ nom: this.nom.trim() || null, lieu: this.lieuId, dureeHeures: this.duree }));
    } catch (e) {
      this.erreur.set(messageErreur(e));
    } finally {
      this.enCours.set(false);
    }
  }

  copier(code: string): void {
    navigator.clipboard?.writeText(code).then(() => this.copie.set(true), () => undefined);
  }
}

@Component({
  selector: 'lr-appareils',
  standalone: true,
  imports: [DatePipe, FormsModule, RouterLink, ChoixRechercheComponent],
  template: `
    <div class="page-header d-print-none">
      <div class="container-xl">
        <div class="row g-2 align-items-center">
          <div class="col">
            <div class="page-pretitle">Téléphones d'écoute</div>
            <h2 class="page-title">Appareils</h2>
          </div>
          <div class="col-auto ms-auto d-flex align-items-center gap-3">
            @if (tempsReel.etat() === 'connecte') {
              <span class="text-secondary small"><span class="status-dot status-dot-animated status-green me-1"></span>En direct</span>
            }
            <button class="btn" (click)="charger(); chargerJournal()"><i class="ti ti-refresh icon"></i>Actualiser</button>
            @if (auth.estAdmin()) {
              <button class="btn btn-primary" (click)="enroler()"><i class="ti ti-key icon"></i>Enrôler un téléphone</button>
            }
          </div>
        </div>
      </div>
    </div>

    <div class="page-body">
      <div class="container-xl">
        <div class="row row-cards mb-3">
          <div class="col-6 col-lg-3"><div class="card card-sm"><div class="card-body d-flex align-items-center">
            <span class="avatar bg-green-lt me-3"><i class="ti ti-ear icon"></i></span>
            <div><div class="h2 m-0">{{ compte('actif') }}</div><div class="text-secondary small">En écoute</div></div>
          </div></div></div>
          <div class="col-6 col-lg-3"><div class="card card-sm"><div class="card-body d-flex align-items-center">
            <span class="avatar bg-red-lt me-3"><i class="ti ti-plug-connected-x icon"></i></span>
            <div><div class="h2 m-0">{{ compte('inactif') }}</div><div class="text-secondary small">Inactifs (plus de signal)</div></div>
          </div></div></div>
          <div class="col-6 col-lg-3"><div class="card card-sm"><div class="card-body d-flex align-items-center">
            <span class="avatar bg-yellow-lt me-3"><i class="ti ti-alert-triangle icon"></i></span>
            <div><div class="h2 m-0">{{ nbAlertes() }}</div><div class="text-secondary small">Alertes du téléphone</div></div>
          </div></div></div>
          <div class="col-6 col-lg-3"><div class="card card-sm"><div class="card-body d-flex align-items-center">
            <span class="avatar bg-secondary-lt me-3"><i class="ti ti-player-pause icon"></i></span>
            <div><div class="h2 m-0">{{ compte('arrete') + compte('inconnu') }}</div><div class="text-secondary small">Écoute arrêtée ou jamais suivie</div></div>
          </div></div></div>
        </div>

        <div class="card">
          <div class="card-header">
            <p class="card-subtitle m-0"><i class="ti ti-info-circle me-1"></i>Un téléphone apparaît ici dès son premier envoi. En écoute, il envoie un signal de vie par minute : sans signal pendant {{ delai() }} min, il passe inactif et une alerte s'affiche.</p>
          </div>
          @if (chargement()) { <div class="progress progress-sm lr-chargement"><div class="progress-bar progress-bar-indeterminate"></div></div> }
          <div class="table-responsive">
            <table class="table table-vcenter card-table">
              <thead><tr><th>Appareil</th><th>Lieu</th><th>État</th><th>Santé</th><th>Dernier signal</th><th>Autorisation</th><th></th></tr></thead>
              <tbody>
                @for (a of appareils(); track a.id) {
                  <tr [class.table-danger]="a.etat === 'inactif'">
                    <td>
                      <div class="d-flex align-items-center">
                        <span class="avatar avatar-sm me-2 bg-azure-lt"><i class="ti ti-device-mobile icon"></i></span>
                        <div>
                          <div class="fw-medium">{{ a.nom ?? a.modele ?? 'Sans nom' }}</div>
                          <div class="text-secondary small text-truncate" style="max-width: 14rem" [title]="a.identifiant">{{ a.modele ?? a.identifiant }} · v{{ a.versionAppli ?? '?' }}</div>
                          @if (a.enrole) {
                            <span class="badge bg-azure-lt mt-1" [title]="'Enrôlé le ' + (a.enroleLe | date: 'dd/MM/yyyy HH:mm' : fuseau)"><i class="ti ti-key me-1"></i>Jeton propre</span>
                          } @else if (a.revoqueLe) {
                            <span class="badge bg-red-lt mt-1" [title]="'Révoqué le ' + (a.revoqueLe | date: 'dd/MM/yyyy HH:mm' : fuseau)"><i class="ti ti-key-off me-1"></i>Révoqué</span>
                          }
                        </div>
                      </div>
                    </td>
                    <td>@if (a.lieu) { <a [routerLink]="['/lieux', a.lieu.id]">{{ a.lieu.nom }}</a> } @else { — }</td>
                    <td>
                      @switch (a.etat) {
                        @case ('actif') { <span class="badge bg-green-lt"><span class="status-dot status-dot-animated status-green me-1"></span>En écoute</span> }
                        @case ('inactif') { <span class="badge bg-red-lt"><i class="ti ti-plug-connected-x me-1"></i>Inactif</span> }
                        @case ('arrete') { <span class="badge bg-secondary-lt"><i class="ti ti-player-pause me-1"></i>Écoute arrêtée</span> }
                        @default {
                          @if (enLigne(a)) { <span class="badge bg-green-lt">Envoie des empreintes</span> } @else { <span class="badge bg-secondary-lt">Non suivi</span> }
                        }
                      }
                      @if (a.etatDepuis && a.etat !== 'inconnu') { <div class="text-secondary small mt-1">{{ depuis(a.etatDepuis) }}</div> }
                      @if (a.alerteLocale) { <div class="text-warning small mt-1 text-wrap" style="max-width: 16rem"><i class="ti ti-alert-triangle me-1"></i>{{ a.alerteLocale }}</div> }
                    </td>
                    <td class="small text-nowrap">
                      @if (a.batteriePct != null || a.temperatureC != null || a.reseau) {
                        <div class="d-flex flex-column gap-1">
                          @if (a.batteriePct != null) {
                            <span [class.text-danger]="a.batteriePct < 20 && !a.enCharge" [title]="a.enCharge ? 'En charge' : 'Sur batterie'">
                              <i class="ti me-1" [class]="iconeBatterie(a)"></i>{{ a.batteriePct }} %@if (a.enCharge) { <i class="ti ti-bolt text-yellow ms-1"></i> }
                            </span>
                          }
                          @if (a.temperatureC != null) {
                            <span [class.text-danger]="a.temperatureC >= 45" title="Température de la batterie"><i class="ti ti-temperature me-1"></i>{{ a.temperatureC.toFixed(1) }} °C</span>
                          }
                          @if (a.reseau) {
                            <span [class.text-danger]="a.reseau === 'aucun'" title="Réseau"><i class="ti me-1" [class]="iconeReseau(a.reseau)"></i>{{ libelleReseau(a.reseau) }}</span>
                          }
                          @if (a.niveauMoyenDb != null) {
                            <span class="text-secondary" title="Niveau sonore moyen de la dernière minute"><i class="ti ti-volume me-1"></i>{{ a.niveauMoyenDb.toFixed(0) }} dB</span>
                          }
                          @if (a.fileAttente) {
                            <span class="text-warning" title="Fenêtres d'écoute gardées sur le téléphone, envoyées au retour du réseau"><i class="ti ti-stack-2 me-1"></i>{{ a.fileAttente }} en attente</span>
                          }
                        </div>
                      } @else { <span class="text-secondary">—</span> }
                    </td>
                    <td class="small">
                      @if (a.dernierSignal ?? a.dernierContact; as d) {
                        {{ depuis(d) }}
                        <div class="text-secondary">{{ d | date: 'dd/MM/yyyy HH:mm' : fuseau }}</div>
                      } @else { — }
                    </td>
                    <td>
                      @if (a.actif) { <span class="badge bg-green-lt">Autorisé</span> } @else { <span class="badge bg-red-lt">Désactivé</span> }
                    </td>
                    <td class="actions">
                      <div class="btn-list flex-nowrap justify-content-end">
                        <button class="btn btn-icon btn-ghost-secondary" (click)="voirJournal(a)" title="Historique de surveillance" aria-label="Historique de surveillance"><i class="ti ti-history icon"></i></button>
                        @if (auth.estAdmin()) {
                          <button class="btn btn-icon btn-ghost-secondary" (click)="ouvrir(a)" title="Modifier" aria-label="Modifier"><i class="ti ti-edit icon"></i></button>
                          @if (a.enrole) {
                            <button class="btn btn-icon btn-ghost-warning" (click)="revoquer(a)" title="Révoquer le jeton du téléphone" aria-label="Révoquer le jeton du téléphone"><i class="ti ti-key-off icon"></i></button>
                          }
                          <button class="btn btn-icon btn-ghost-danger" (click)="supprimer(a)" title="Supprimer" aria-label="Supprimer"><i class="ti ti-trash icon"></i></button>
                        }
                      </div>
                    </td>
                  </tr>
                } @empty {
                  @if (!chargement()) {
                    <tr><td colspan="7"><div class="empty py-4"><div class="empty-icon"><i class="ti ti-device-mobile-off icon"></i></div><p class="empty-title">Aucun appareil pour l'instant</p></div></td></tr>
                  }
                }
              </tbody>
            </table>
          </div>
        </div>

        @if (auth.estAdmin() && codes().length) {
          <div class="card mt-3">
            <div class="card-header"><h3 class="card-title"><i class="ti ti-key me-2"></i>Codes d'enrôlement</h3></div>
            <div class="table-responsive">
              <table class="table table-vcenter card-table">
                <thead><tr><th>Code</th><th>Téléphone</th><th>Lieu</th><th>Statut</th><th></th></tr></thead>
                <tbody>
                  @for (e of codes(); track e.id) {
                    <tr>
                      <td><code class="fs-3">{{ e.code }}</code></td>
                      <td>{{ e.appareil?.nom ?? e.nom ?? '—' }}</td>
                      <td>{{ e.lieu?.nom ?? '—' }}</td>
                      <td>
                        @switch (e.statut) {
                          @case ('actif') { <span class="badge bg-green-lt">Valable</span><div class="text-secondary small">jusqu'au {{ e.expireLe | date: 'dd/MM HH:mm' : fuseau }}</div> }
                          @case ('utilise') { <span class="badge bg-azure-lt">Utilisé</span><div class="text-secondary small">le {{ e.utiliseLe | date: 'dd/MM HH:mm' : fuseau }}</div> }
                          @default { <span class="badge bg-secondary-lt">Expiré</span> }
                        }
                      </td>
                      <td class="actions">
                        @if (e.statut === 'actif') {
                          <button class="btn btn-icon btn-ghost-danger" (click)="supprimerCode(e)" title="Annuler ce code" aria-label="Annuler ce code"><i class="ti ti-trash icon"></i></button>
                        }
                      </td>
                    </tr>
                  }
                </tbody>
              </table>
            </div>
          </div>
        }

        <div class="card mt-3" id="journal-surveillance">
          <div class="card-header">
            <h3 class="card-title"><i class="ti ti-heartbeat me-2"></i>Journal de surveillance</h3>
            <div class="card-actions">
              <lr-choix-recherche taille="sm" ariaLabel="Filtrer par appareil" [options]="optionsAppareils()" tous="Tous les appareils" placeholder="Nom ou modèle…" [ngModel]="filtreAppareil()" (ngModelChange)="filtreAppareil.set($event); chargerJournal()" />
            </div>
          </div>
          <div class="list-group list-group-flush">
            @for (e of journal(); track e.id) {
              <div class="list-group-item">
                <div class="row align-items-center g-3">
                  <div class="col-auto"><span class="avatar avatar-sm" [class]="couleurEvenement(e)"><i class="ti icon" [class]="iconeEvenement(e)"></i></span></div>
                  <div class="col">
                    <div class="fw-medium">{{ e.appareilNom }}</div>
                    <div class="text-secondary small text-wrap">{{ e.message }}</div>
                  </div>
                  <div class="col-auto text-secondary small text-end">{{ depuis(e.createdAt) }}<div>{{ e.createdAt | date: 'dd/MM HH:mm' : fuseau }}</div></div>
                </div>
              </div>
            } @empty {
              <div class="empty py-4"><div class="empty-icon"><i class="ti ti-heartbeat icon"></i></div><p class="empty-title">Aucun événement</p><p class="empty-subtitle text-secondary">Démarrages, arrêts, pertes de signal et alertes apparaîtront ici.</p></div>
            }
          </div>
        </div>
      </div>
    </div>
  `,
})
export class AppareilsComponent implements OnInit, OnDestroy {
  private readonly api = inject(ApiService);
  private readonly dialogue = inject(Dialogue);
  private readonly toasts = inject(Toasts);
  private readonly destroyRef = inject(DestroyRef);
  readonly auth = inject(AuthService);
  readonly tempsReel = inject(TempsReelService);
  readonly fuseau = DECALAGE_FUSEAU;
  readonly appareils = signal<Appareil[]>([]);
  readonly journal = signal<EvenementAppareil[]>([]);
  readonly codes = signal<Enrolement[]>([]);
  readonly filtreAppareil = signal<number | null>(null);
  readonly optionsAppareils = computed<Option[]>(() => this.appareils().map((a) => ({ id: a.id, libelle: a.nom ?? a.modele ?? a.identifiant.slice(0, 8), detail: a.nom ? a.modele : null })));
  readonly chargement = signal(false);
  readonly delai = signal(10);
  /** Horloge de la page : fait avancer les « il y a … » sans recharger. */
  private readonly maintenant = signal(Date.now());
  private lieux: Lieu[] = [];
  private minuterie: ReturnType<typeof setInterval> | null = null;
  private rechargement: ReturnType<typeof setTimeout> | null = null;

  ngOnInit(): void {
    this.charger();
    this.chargerJournal();
    this.chargerCodes();
    this.api.tout<Lieu>('lieux').then((l) => (this.lieux = l)).catch(() => undefined);
    this.api.reglages().then((r) => {
      const d = r.reglages.find((x) => x.cle === 'surveillance.delai_inactivite_min');
      if (d) this.delai.set(Number(d.valeur));
    }).catch(() => undefined);

    // Les changements d'état arrivent en direct ; la santé (batterie, réseau…) est relue chaque minute.
    this.tempsReel.evenements$.pipe(takeUntilDestroyed(this.destroyRef)).subscribe((e) => {
      this.appareils.update((l) => l.map((a) => (a.id === e.appareil.id ? { ...a, etat: e.appareil.etat, etatDepuis: e.date } : a)));
      if (this.filtreAppareil() === null || this.filtreAppareil() === e.appareil.id) {
        this.journal.update((j) => [
          { id: e.id, appareilId: e.appareil.id, appareilNom: e.appareil.nom, type: e.type, niveau: e.niveau, message: e.message, createdAt: e.date },
          ...j.filter((x) => x.id !== e.id),
        ].slice(0, 50));
      }
      this.rechargerBientot();
    });
    this.minuterie = setInterval(() => {
      this.maintenant.set(Date.now());
      if (document.visibilityState === 'visible') this.charger(true);
    }, 60_000);
  }

  ngOnDestroy(): void {
    if (this.minuterie) clearInterval(this.minuterie);
    if (this.rechargement) clearTimeout(this.rechargement);
  }

  compte(etat: string): number {
    return this.appareils().filter((a) => (a.etat ?? 'inconnu') === etat).length;
  }

  nbAlertes(): number {
    return this.appareils().filter((a) => !!a.alerteLocale).length;
  }

  /** Ancien comportement, pour les téléphones dont l'appli n'envoie pas encore de signal de vie. */
  enLigne(a: Appareil): boolean {
    return !!a.dernierContact && this.maintenant() - Date.parse(a.dernierContact) < 120_000;
  }

  depuis(iso: string): string {
    const s = Math.max(0, (this.maintenant() - Date.parse(iso)) / 1000);
    if (s < 60) return "à l'instant";
    if (s < 3600) return `il y a ${Math.floor(s / 60)} min`;
    if (s < 86400) return `il y a ${Math.floor(s / 3600)} h ${String(Math.floor((s % 3600) / 60)).padStart(2, '0')}`;
    return `il y a ${Math.floor(s / 86400)} j`;
  }

  iconeBatterie(a: Appareil): string {
    if (a.enCharge) return 'ti-battery-charging';
    const p = a.batteriePct ?? 0;
    return p >= 90 ? 'ti-battery-4' : p >= 60 ? 'ti-battery-3' : p >= 35 ? 'ti-battery-2' : p >= 15 ? 'ti-battery-1' : 'ti-battery';
  }

  iconeReseau(r: string): string {
    return r === 'wifi' ? 'ti-wifi' : r === 'mobile' ? 'ti-antenna-bars-5' : r === 'ethernet' ? 'ti-network' : 'ti-wifi-off';
  }

  libelleReseau(r: string): string {
    return r === 'wifi' ? 'Wi-Fi' : r === 'mobile' ? 'Données mobiles' : r === 'ethernet' ? 'Ethernet' : r === 'aucun' ? 'Hors ligne' : r;
  }

  iconeEvenement(e: EvenementAppareil): string {
    return {
      demarre: 'ti-player-play',
      arrete: 'ti-player-pause',
      inactif: 'ti-plug-connected-x',
      retabli: 'ti-plug-connected',
      alerte: 'ti-alert-triangle',
      alerte_levee: 'ti-circle-check',
      enrole: 'ti-key',
      revoque: 'ti-key-off',
    }[e.type];
  }

  couleurEvenement(e: EvenementAppareil): string {
    return { erreur: 'bg-red-lt', alerte: 'bg-yellow-lt', succes: 'bg-green-lt', info: 'bg-azure-lt' }[e.niveau] ?? 'bg-secondary-lt';
  }

  async charger(silencieux = false): Promise<void> {
    if (!silencieux) this.chargement.set(true);
    try {
      this.appareils.set(await this.api.tout<Appareil>('appareils'));
      this.maintenant.set(Date.now());
    } catch (e) {
      if (!silencieux) this.toasts.erreur(e);
    } finally {
      this.chargement.set(false);
    }
  }

  async chargerJournal(): Promise<void> {
    try {
      const p = await this.api.liste<EvenementAppareil>('evenements-appareils', { appareil: this.filtreAppareil(), itemsPerPage: 50 });
      this.journal.set(p.items);
    } catch {
      // Le tableau reste utilisable même si le journal ne répond pas.
    }
  }

  async chargerCodes(): Promise<void> {
    if (!this.auth.estAdmin()) return;
    try {
      this.codes.set((await this.api.enrolements()).enrolements);
    } catch {
      // Section secondaire : silencieuse si l'API ne répond pas.
    }
  }

  async enroler(): Promise<void> {
    await this.dialogue.ouvrir<boolean>(EnrolementDialogComponent, { lieux: this.lieux });
    this.chargerCodes();
  }

  async supprimerCode(e: Enrolement): Promise<void> {
    if (!(await this.dialogue.confirmer(`Annuler le code ${e.code} ?`, "Il ne pourra plus servir à enrôler un téléphone.", 'Annuler le code'))) return;
    try {
      await this.api.supprimerEnrolement(e.id);
      this.chargerCodes();
    } catch (err) {
      this.toasts.erreur(err);
    }
  }

  async revoquer(a: Appareil): Promise<void> {
    const ok = await this.dialogue.confirmer(
      `Révoquer ${a.nom ?? a.modele ?? 'ce téléphone'} ?`,
      "Son jeton est refusé immédiatement et ses envois aussi, même avec un compte agent. Pour le remettre en service, enrôlez-le avec un nouveau code.",
      'Révoquer',
    );
    if (!ok) return;
    try {
      await this.api.revoquerAppareil(a.id);
      this.toasts.succes('Téléphone révoqué.');
      this.charger();
      this.chargerJournal();
    } catch (e) {
      this.toasts.erreur(e);
    }
  }

  voirJournal(a: Appareil): void {
    this.filtreAppareil.set(a.id);
    this.chargerJournal();
    document.getElementById('journal-surveillance')?.scrollIntoView({ behavior: 'smooth' });
  }

  /** Plusieurs événements peuvent arriver d'un coup (plusieurs téléphones coupés ensemble) : un seul rechargement. */
  private rechargerBientot(): void {
    if (this.rechargement) clearTimeout(this.rechargement);
    this.rechargement = setTimeout(() => {
      this.rechargement = null;
      this.charger(true);
    }, 1500);
  }

  async ouvrir(a: Appareil): Promise<void> {
    if (await this.dialogue.ouvrir<boolean>(AppareilDialogComponent, { appareil: a, lieux: this.lieux })) {
      this.toasts.succes('Appareil modifié.');
      this.charger();
    }
  }

  async supprimer(a: Appareil): Promise<void> {
    const ok = await this.dialogue.confirmer('Supprimer cet appareil ?', 'Son journal de détections sera supprimé ; les diffusions déjà comptées sont conservées.');
    if (!ok) {
      return;
    }
    try {
      await this.api.supprimer('appareils', a.id);
      this.toasts.succes('Appareil supprimé.');
      this.charger();
      this.chargerJournal();
    } catch (e) {
      this.toasts.erreur(e);
    }
  }
}
