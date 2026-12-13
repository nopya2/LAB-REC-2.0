import { Component, OnInit, inject, signal } from '@angular/core';
import { FormBuilder, FormsModule, ReactiveFormsModule, Validators } from '@angular/forms';
import { RouterLink } from '@angular/router';
import { ApiService } from '../core/api.service';
import { AuthService } from '../core/auth.service';
import { messageErreur } from '../core/auth.interceptor';
import { Bareme, Lieu, TYPES_LIEU } from '../core/models';
import { DONNEES_DIALOGUE, Dialogue, DialogueRef, EnteteDialogueComponent } from '../ui/dialogue';
import { Page, PaginationComponent } from '../ui/pagination.component';
import { Toasts } from '../ui/toasts';
import { Referentiels } from '../core/referentiels.service';

const JOURS = ['Lundi', 'Mardi', 'Mercredi', 'Jeudi', 'Vendredi', 'Samedi', 'Dimanche'];

@Component({
  selector: 'lr-lieu-dialog',
  standalone: true,
  imports: [ReactiveFormsModule, FormsModule, EnteteDialogueComponent],
  template: `
    <lr-entete-dialogue [titre]="data ? 'Modifier le lieu' : 'Nouveau lieu'" />
    <div class="modal-body">
      <form [formGroup]="form" (ngSubmit)="enregistrer()" id="form-lieu">
        <div class="row g-3">
          <div class="col-12">
            <label class="form-label required" for="l-nom">Nom de l'établissement</label>
            <input id="l-nom" class="form-control" formControlName="nom" [class.is-invalid]="form.controls.nom.invalid && form.controls.nom.touched" />
            <div class="invalid-feedback">Le nom est obligatoire.</div>
          </div>
          <div class="col-md-6">
            <label class="form-label" for="l-type">Type</label>
            <select id="l-type" class="form-select" formControlName="type">
              @for (t of types; track t[0]) { <option [value]="t[0]">{{ t[1] }}</option> }
            </select>
          </div>
          <div class="col-md-3">
            <label class="form-label" for="l-ville">Ville</label>
            <input id="l-ville" class="form-control" formControlName="ville" placeholder="Libreville" />
          </div>
          <div class="col-md-3">
            <label class="form-label" for="l-quartier">Quartier</label>
            <input id="l-quartier" class="form-control" formControlName="quartier" placeholder="Louis" />
          </div>
          <div class="col-12">
            <label class="form-label" for="l-adresse">Adresse</label>
            <input id="l-adresse" class="form-control" formControlName="adresse" />
          </div>
          <div class="col-md-5">
            <label class="form-label" for="l-lat">Latitude</label>
            <input id="l-lat" type="number" step="0.000001" class="form-control" formControlName="latitude" [class.is-invalid]="form.controls.latitude.invalid" />
          </div>
          <div class="col-md-5">
            <label class="form-label" for="l-lng">Longitude</label>
            <input id="l-lng" type="number" step="0.000001" class="form-control" formControlName="longitude" [class.is-invalid]="form.controls.longitude.invalid" />
          </div>
          <div class="col-md-2 d-flex align-items-end">
            <button type="button" class="btn btn-icon w-100" (click)="maPosition()" title="Utiliser ma position" aria-label="Utiliser ma position"><i class="ti ti-current-location icon"></i></button>
          </div>
          <div class="col-md-6">
            <label class="form-label" for="l-exp">Exploitant</label>
            <input id="l-exp" class="form-control" formControlName="exploitantNom" />
          </div>
          <div class="col-md-6">
            <label class="form-label" for="l-tel">Téléphone de l'exploitant</label>
            <input id="l-tel" class="form-control" formControlName="exploitantTelephone" placeholder="+241 …" />
          </div>

          <div class="col-12"><div class="hr-text my-2">Caractéristiques pour la redevance</div></div>
          <div class="col-md-4">
            <label class="form-label" for="l-cat">Catégorie</label>
            <select id="l-cat" class="form-select" formControlName="categorie">
              <option [ngValue]="null">Non classé</option>
              @for (c of referentiels.options('categorie_lieu', data?.categorie); track c.code) { <option [ngValue]="c.code">{{ c.libelle }}{{ c.actif ? '' : ' (désactivée)' }}</option> }
            </select>
          </div>
          <div class="col-md-4">
            <label class="form-label" for="l-surf">Surface</label>
            <div class="input-group">
              <input id="l-surf" type="number" min="1" class="form-control" formControlName="surfaceM2" [class.is-invalid]="form.controls.surfaceM2.invalid" />
              <span class="input-group-text">m²</span>
            </div>
          </div>
          <div class="col-md-4">
            <label class="form-label" for="l-places">Places assises</label>
            <input id="l-places" type="number" min="1" class="form-control" formControlName="nbPlaces" [class.is-invalid]="form.controls.nbPlaces.invalid" />
          </div>
          <div class="col-12 d-flex flex-wrap gap-4">
            <label class="form-check form-switch m-0"><input class="form-check-input" type="checkbox" formControlName="musiqueLive" /><span class="form-check-label">Musique live</span></label>
            <label class="form-check form-switch m-0"><input class="form-check-input" type="checkbox" formControlName="soirees" /><span class="form-check-label">Soirées</span></label>
            <label class="form-check form-switch m-0"><input class="form-check-input" type="checkbox" formControlName="ouvertureNuit" /><span class="form-check-label">Ouverture de nuit</span></label>
            <label class="form-check form-switch m-0"><input class="form-check-input" type="checkbox" formControlName="saisonnier" /><span class="form-check-label">Saisonnier</span></label>
          </div>
          <div class="col-12">
            <label class="form-label" for="l-bareme">Barème</label>
            <select id="l-bareme" class="form-select" formControlName="baremeImpose">
              <option [ngValue]="null">Selon le type d'établissement</option>
              @for (b of baremes(); track b.id) { <option [ngValue]="b['@id']">{{ b.nom }}{{ b.actif ? '' : ' (inactif)' }}</option> }
            </select>
            <div class="form-hint">
              @if (estAdmin) { Imposer un barème remplace celui du type d'établissement pour ce lieu. }
              @else { Seul un administrateur peut imposer un barème. }
              Les avis déjà calculés gardent les caractéristiques connues au moment du calcul.
            </div>
          </div>

          <div class="col-12">
            <div class="d-flex align-items-center mb-2">
              <span class="form-label m-0">Heures d'ouverture</span>
              <button type="button" class="btn btn-sm btn-ghost-primary ms-auto" (click)="copierLundi()" title="Appliquer les horaires du lundi aux autres jours">
                <i class="ti ti-copy me-1"></i>Lundi sur tous les jours
              </button>
            </div>
            <div class="table-responsive">
              <table class="table table-sm table-vcenter mb-1">
                <tbody>
                  @for (j of horaires; track j.jour) {
                    <tr>
                      <td class="w-1 text-nowrap">
                        <label class="form-check form-switch m-0">
                          <input class="form-check-input" type="checkbox" [(ngModel)]="j.ouvert" [ngModelOptions]="{ standalone: true }" [attr.aria-label]="'Ouvert le ' + j.libelle" />
                          <span class="form-check-label">{{ j.libelle }}</span>
                        </label>
                      </td>
                      @if (j.ouvert) {
                        <td><input type="time" class="form-control form-control-sm" [(ngModel)]="j.debut" [ngModelOptions]="{ standalone: true }" [attr.aria-label]="'Ouverture le ' + j.libelle" /></td>
                        <td class="w-1 text-secondary">à</td>
                        <td><input type="time" class="form-control form-control-sm" [(ngModel)]="j.fin" [ngModelOptions]="{ standalone: true }" [attr.aria-label]="'Fermeture le ' + j.libelle" /></td>
                        <td class="w-1 text-secondary small text-nowrap">{{ j.fin && j.debut && j.fin <= j.debut ? 'le lendemain' : '' }}</td>
                      } @else {
                        <td colspan="4" class="text-secondary small">Fermé</td>
                      }
                    </tr>
                  }
                </tbody>
              </table>
            </div>
            <div class="form-hint">
              Servent à l'indicateur de couverture (heures écoutées / heures d'ouverture). Une fermeture plus tôt que
              l'ouverture passe minuit. Tous les jours fermés : horaires non renseignés.
            </div>
          </div>

          <div class="col-12">
            <label class="form-check form-switch m-0">
              <input class="form-check-input" type="checkbox" formControlName="actif" />
              <span class="form-check-label">Lieu actif (proposé dans l'appli)</span>
            </label>
          </div>
        </div>
      </form>
      @if (erreur()) { <div class="alert alert-danger mt-3 mb-0">{{ erreur() }}</div> }
    </div>
    <div class="modal-footer">
      <button type="button" class="btn me-auto" (click)="ref.fermer()">Annuler</button>
      <button type="submit" form="form-lieu" class="btn btn-primary" [disabled]="form.invalid || enCours()">Enregistrer</button>
    </div>
  `,
})
export class LieuDialogComponent implements OnInit {
  readonly data = inject(DONNEES_DIALOGUE) as Lieu | null;
  readonly ref = inject(DialogueRef<boolean>);
  private readonly api = inject(ApiService);
  readonly referentiels = inject(Referentiels);
  readonly estAdmin = inject(AuthService).estAdmin();
  readonly baremes = signal<Bareme[]>([]);
  readonly types = Object.entries(TYPES_LIEU);
  readonly enCours = signal(false);
  readonly erreur = signal<string | null>(null);
  readonly form = inject(FormBuilder).group({
    nom: [this.data?.nom ?? '', Validators.required],
    type: [this.data?.type ?? 'bar'],
    ville: [this.data?.ville ?? ''],
    quartier: [this.data?.quartier ?? ''],
    adresse: [this.data?.adresse ?? ''],
    latitude: [this.data?.latitude ?? (null as number | null), [Validators.min(-90), Validators.max(90)]],
    longitude: [this.data?.longitude ?? (null as number | null), [Validators.min(-180), Validators.max(180)]],
    exploitantNom: [this.data?.exploitantNom ?? ''],
    exploitantTelephone: [this.data?.exploitantTelephone ?? ''],
    actif: [this.data?.actif ?? true],
    categorie: [this.data?.categorie ?? (null as string | null)],
    surfaceM2: [this.data?.surfaceM2 ?? (null as number | null), [Validators.min(1), Validators.max(100000)]],
    nbPlaces: [this.data?.nbPlaces ?? (null as number | null), [Validators.min(1), Validators.max(100000)]],
    musiqueLive: [this.data?.musiqueLive ?? false],
    soirees: [this.data?.soirees ?? false],
    ouvertureNuit: [this.data?.ouvertureNuit ?? false],
    saisonnier: [this.data?.saisonnier ?? false],
    baremeImpose: [{ value: this.data?.baremeImpose ? `/api/baremes/${this.data.baremeImpose.id}` : (null as string | null), disabled: !this.estAdmin }],
  });

  /** Une plage par jour à l'écran ; d'éventuelles plages supplémentaires (saisies par l'API) sont conservées. */
  readonly horaires = JOURS.map((libelle, i) => {
    const plages = this.data?.horaires?.[String(i + 1)] ?? [];
    return { jour: i + 1, libelle, ouvert: plages.length > 0, debut: plages[0]?.[0] ?? '18:00', fin: plages[0]?.[1] ?? '02:00', autres: plages.slice(1) };
  });

  copierLundi(): void {
    const l = this.horaires[0];
    this.horaires.forEach((j) => Object.assign(j, { ouvert: l.ouvert, debut: l.debut, fin: l.fin }));
  }

  private horairesSaisis(): Record<string, [string, string][]> | null {
    if (!this.horaires.some((j) => j.ouvert)) return null;
    return Object.fromEntries(this.horaires.map((j) => [String(j.jour), j.ouvert && j.debut && j.fin ? [[j.debut, j.fin] as [string, string], ...j.autres] : []]));
  }

  ngOnInit(): void {
    this.api.tout<Bareme>('baremes').then((b) => this.baremes.set(b), () => undefined);
    void this.referentiels.charger();
  }

  maPosition(): void {
    navigator.geolocation?.getCurrentPosition(
      (p) => this.form.patchValue({ latitude: +p.coords.latitude.toFixed(6), longitude: +p.coords.longitude.toFixed(6) }),
      () => this.erreur.set('Position indisponible.'),
    );
  }

  async enregistrer(): Promise<void> {
    if (this.form.invalid) {
      this.form.markAllAsTouched();
      return;
    }
    this.enCours.set(true);
    const v = this.form.getRawValue();
    const nombre = (x: unknown) => (x === null || x === '' ? null : Number(x));
    const corps: Record<string, unknown> = {
      ...v, latitude: nombre(v.latitude), longitude: nombre(v.longitude), surfaceM2: nombre(v.surfaceM2), nbPlaces: nombre(v.nbPlaces),
      ville: v.ville || null, quartier: v.quartier || null, horaires: this.horairesSaisis(),
    };
    if (!this.estAdmin) delete corps['baremeImpose'];
    try {
      if (this.data) {
        await this.api.modifier('lieux', this.data.id, corps);
      } else {
        await this.api.creer('lieux', corps);
      }
      this.ref.fermer(true);
    } catch (e) {
      this.erreur.set(messageErreur(e));
    } finally {
      this.enCours.set(false);
    }
  }
}

@Component({
  selector: 'lr-lieux',
  standalone: true,
  imports: [FormsModule, PaginationComponent, RouterLink],
  template: `
    <div class="page-header d-print-none">
      <div class="container-xl">
        <div class="row g-2 align-items-center">
          <div class="col">
            <div class="page-pretitle">Établissements suivis</div>
            <h2 class="page-title">Lieux</h2>
          </div>
          <div class="col-auto ms-auto">
            <button class="btn btn-primary" (click)="ouvrir(null)"><i class="ti ti-plus icon"></i>Nouveau lieu</button>
          </div>
        </div>
      </div>
    </div>

    <div class="page-body">
      <div class="container-xl">
        <div class="card">
          <div class="card-body border-bottom py-3">
            <div class="row g-2">
              <div class="col-md-4">
                <div class="input-icon">
                  <span class="input-icon-addon"><i class="ti ti-search icon"></i></span>
                  <input class="form-control" placeholder="Nom…" [(ngModel)]="nom" (input)="rechercher()" aria-label="Rechercher un lieu" />
                </div>
              </div>
              <div class="col-md-4"><input class="form-control" placeholder="Ville ou quartier…" [(ngModel)]="ville" (input)="rechercher()" aria-label="Ville" /></div>
              <div class="col-md-3">
                <select class="form-select" [(ngModel)]="type" (ngModelChange)="page = 0; charger()" aria-label="Type de lieu">
                  <option [ngValue]="null">Tous les types</option>
                  @for (t of types; track t[0]) { <option [ngValue]="t[0]">{{ t[1] }}</option> }
                </select>
              </div>
            </div>
          </div>
          @if (chargement()) { <div class="progress progress-sm lr-chargement"><div class="progress-bar progress-bar-indeterminate"></div></div> }
          <div class="table-responsive">
            <table class="table table-vcenter card-table">
              <thead><tr><th>Lieu</th><th>Adresse</th><th>GPS</th><th>Exploitant</th><th>État</th><th></th></tr></thead>
              <tbody>
                @for (l of lieux(); track l.id) {
                  <tr>
                    <td><a class="fw-medium" [routerLink]="['/lieux', l.id]">{{ l.nom }}</a><div class="text-secondary small">{{ libelleType(l.type) }}{{ l.categorie ? ' · ' + referentiels.libelle('categorie_lieu', l.categorie) : '' }}@if (l.baremeImpose) { · <span title="Barème imposé">{{ l.baremeImpose.nom }}</span> }</div></td>
                    <td>{{ l.adresse ?? '' }}<div class="text-secondary small">{{ zone(l) }}</div></td>
                    <td class="text-secondary small">{{ l.latitude != null ? l.latitude + ', ' + l.longitude : '—' }}</td>
                    <td>{{ l.exploitantNom ?? '—' }}<div class="text-secondary small">{{ l.exploitantTelephone ?? '' }}</div></td>
                    <td>
                      @if (l.actif) { <span class="badge bg-green-lt">Actif</span> } @else { <span class="badge bg-secondary-lt">Inactif</span> }
                    </td>
                    <td class="actions">
                      <div class="btn-list flex-nowrap justify-content-end">
                        <a class="btn btn-icon btn-ghost-secondary" [routerLink]="['/redevances/simulateur']" [queryParams]="{ lieu: l.id }" title="Simuler la redevance" aria-label="Simuler la redevance"><i class="ti ti-calculator icon"></i></a>
                        <button class="btn btn-icon btn-ghost-secondary" (click)="ouvrir(l)" title="Modifier" aria-label="Modifier"><i class="ti ti-edit icon"></i></button>
                        @if (auth.estAdmin()) {
                          <button class="btn btn-icon btn-ghost-danger" (click)="supprimer(l)" title="Supprimer" aria-label="Supprimer"><i class="ti ti-trash icon"></i></button>
                        }
                      </div>
                    </td>
                  </tr>
                } @empty {
                  @if (!chargement()) {
                    <tr><td colspan="6"><div class="empty py-4"><div class="empty-icon"><i class="ti ti-building-store icon"></i></div><p class="empty-title">Aucun lieu</p></div></td></tr>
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
export class LieuxComponent implements OnInit {
  private readonly api = inject(ApiService);
  private readonly dialogue = inject(Dialogue);
  private readonly toasts = inject(Toasts);
  readonly auth = inject(AuthService);
  readonly referentiels = inject(Referentiels);
  readonly types = Object.entries(TYPES_LIEU);
  readonly lieux = signal<Lieu[]>([]);
  readonly total = signal(0);
  readonly chargement = signal(false);
  nom = '';
  ville = '';
  type: string | null = null;
  page = 0;
  taille = 20;
  private minuteur?: ReturnType<typeof setTimeout>;

  ngOnInit(): void {
    this.charger();
    void this.referentiels.charger();
  }

  zone(l: Lieu): string {
    return [l.quartier, l.ville].filter((x) => !!x).join(', ');
  }

  libelleType(t: string): string {
    return TYPES_LIEU[t] ?? t;
  }

  rechercher(): void {
    clearTimeout(this.minuteur);
    this.minuteur = setTimeout(() => {
      this.page = 0;
      this.charger();
    }, 300);
  }

  paginer(p: Page): void {
    this.page = p.page;
    this.taille = p.taille;
    this.charger();
  }

  async charger(): Promise<void> {
    this.chargement.set(true);
    try {
      const p = await this.api.liste<Lieu>('lieux', { page: this.page + 1, itemsPerPage: this.taille, nom: this.nom, ville: this.ville, type: this.type });
      this.lieux.set(p.items);
      this.total.set(p.total);
    } catch (e) {
      this.toasts.erreur(e);
    } finally {
      this.chargement.set(false);
    }
  }

  async ouvrir(l: Lieu | null): Promise<void> {
    if (await this.dialogue.ouvrir<boolean>(LieuDialogComponent, l, 'lg')) {
      this.toasts.succes(l ? 'Lieu modifié.' : 'Lieu créé.');
      this.charger();
    }
  }

  async supprimer(l: Lieu): Promise<void> {
    const ok = await this.dialogue.confirmer(
      `Supprimer « ${l.nom} » ?`,
      'Toutes ses diffusions seront supprimées. Pour simplement ne plus le proposer dans l\'appli, rendez-le inactif.',
    );
    if (!ok) {
      return;
    }
    try {
      await this.api.supprimer('lieux', l.id);
      this.toasts.succes(`« ${l.nom} » a été supprimé.`);
      this.charger();
    } catch (e) {
      this.toasts.erreur(e);
    }
  }
}
