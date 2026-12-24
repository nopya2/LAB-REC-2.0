import { Component, DestroyRef, OnInit, computed, inject, signal } from '@angular/core';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import { HttpClient } from '@angular/common/http';
import { firstValueFrom } from 'rxjs';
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
import { ChoixRechercheComponent, Option, optionsDe } from '../ui/choix-recherche.component';
import { SaisieSuggereeComponent, Suggestion } from '../ui/saisie-suggeree.component';
import { ChoixPositionComponent } from '../charts/choix-position.component';
import { ErreurFormulaireComponent } from '../ui/erreur-formulaire.component';

const JOURS = ['Lundi', 'Mardi', 'Mercredi', 'Jeudi', 'Vendredi', 'Samedi', 'Dimanche'];

@Component({
  selector: 'lr-lieu-dialog',
  standalone: true,
  imports: [ErreurFormulaireComponent, ReactiveFormsModule, FormsModule, EnteteDialogueComponent, ChoixRechercheComponent, SaisieSuggereeComponent, ChoixPositionComponent],
  styles: `
    .lr-section { margin: 1.75rem 0 .85rem; padding-bottom: .4rem; border-bottom: 1px solid var(--tblr-border-color); font-size: .95rem; font-weight: 600; display: flex; align-items: center; }
    .lr-section h3 { font-size: .95rem; font-weight: 600; }
    form > .lr-section:first-child { margin-top: 0; }
    .lr-section i.ti { color: var(--tblr-primary); font-size: 1.15rem; margin-right: .5rem; }
    .lr-options { padding: .25rem 0; }
  `,
  template: `
    <lr-entete-dialogue [titre]="data ? 'Modifier le lieu' : 'Nouveau lieu'" />
    <div class="modal-body">
      <form [formGroup]="form" (ngSubmit)="enregistrer()" id="form-lieu">
        <!-- Établissement -->
        <h3 class="lr-section"><i class="ti ti-building-store"></i>Établissement</h3>
        <div class="row g-3">
          <div class="col-md-8">
            <label class="form-label required" for="l-nom">Nom de l'établissement</label>
            <input id="l-nom" class="form-control" formControlName="nom" maxlength="150" [class.is-invalid]="form.controls.nom.invalid && form.controls.nom.touched" />
            <div class="invalid-feedback">Le nom est obligatoire.</div>
          </div>
          <div class="col-md-4">
            <label class="form-label" for="l-type">Type</label>
            <lr-choix-recherche inputId="l-type" formControlName="type" [options]="optionsTypes" [vide]="false" placeholder="Rechercher un type…" />
          </div>
          <div class="col-md-6">
            <label class="form-label" for="l-exp">Exploitant</label>
            <input id="l-exp" class="form-control" formControlName="exploitantNom" placeholder="Nom du gérant ou de la société" />
          </div>
          <div class="col-md-6">
            <label class="form-label" for="l-tel">Téléphone de l'exploitant</label>
            <div class="input-icon">
              <span class="input-icon-addon"><i class="ti ti-phone"></i></span>
              <input id="l-tel" type="tel" class="form-control" formControlName="exploitantTelephone" placeholder="+241 …" />
            </div>
          </div>
        </div>

        <!-- Localisation -->
        <h3 class="lr-section"><i class="ti ti-map-pin"></i>Localisation</h3>
        <div class="row g-3">
          <div class="col-md-6">
            <label class="form-label" for="l-ville">Ville</label>
            <lr-choix-recherche inputId="l-ville" formControlName="ville" [options]="optionsVilles()" [source]="sourceVilles" tous="Non renseignée" placeholder="Rechercher une ville…" />
          </div>
          <div class="col-md-6">
            <label class="form-label" for="l-quartier">Quartier</label>
            <lr-saisie-suggeree inputId="l-quartier" formControlName="quartier" [suggestions]="quartiers()" [maxlength]="120"
              [titre]="form.controls.ville.value ? 'Quartiers déjà saisis à ' + form.controls.ville.value : 'Quartiers déjà saisis'" placeholder="Ex. : Louis, Nzeng-Ayong…" />
          </div>
          <div class="col-12">
            <label class="form-label" for="l-adresse">Adresse</label>
            <textarea id="l-adresse" class="form-control" rows="2" maxlength="255" formControlName="adresse" placeholder="Rue, repère (ex. : face à la pharmacie), boîte postale…"></textarea>
          </div>
          <div class="col-sm-6 col-md-4">
            <label class="form-label" for="l-lat">Latitude</label>
            <input id="l-lat" type="number" step="0.000001" class="form-control" formControlName="latitude" (paste)="collerCoordonnees($event)" [class.is-invalid]="form.controls.latitude.invalid" />
          </div>
          <div class="col-sm-6 col-md-4">
            <label class="form-label" for="l-lng">Longitude</label>
            <input id="l-lng" type="number" step="0.000001" class="form-control" formControlName="longitude" (paste)="collerCoordonnees($event)" [class.is-invalid]="form.controls.longitude.invalid" />
          </div>
          <div class="col-md-4 d-flex align-items-end gap-2">
            <button type="button" class="btn flex-fill" (click)="maPosition()" [disabled]="localisation()" title="Utiliser la position de cet appareil">
              @if (localisation()) { <span class="spinner-border spinner-border-sm me-2"></span> } @else { <i class="ti ti-current-location me-1"></i> }
              Ma position
            </button>
            <button type="button" class="btn btn-icon" [class.active]="carteOuverte()" (click)="carteOuverte.set(!carteOuverte())"
              [title]="carteOuverte() ? 'Masquer la carte' : 'Choisir sur la carte'" [attr.aria-pressed]="carteOuverte()" aria-label="Choisir sur la carte">
              <i class="ti ti-map-search icon"></i>
            </button>
          </div>
          @if (messagePosition(); as m) {
            <div class="col-12"><div class="alert alert-warning py-2 mb-0 small" role="status"><i class="ti ti-info-circle me-1"></i>{{ m }}</div></div>
          }
          @if (carteOuverte()) {
            <div class="col-12">
              <lr-choix-position [latitude]="nombre(form.controls.latitude.value)" [longitude]="nombre(form.controls.longitude.value)" (choisie)="positionChoisie($event)" />
              <div class="form-hint">Cliquez sur la carte pour placer le lieu, puis faites glisser le repère pour ajuster. Vous pouvez aussi coller « latitude, longitude » copiées depuis Google Maps.</div>
            </div>
          }
        </div>

        <!-- Redevance -->
        <h3 class="lr-section"><i class="ti ti-receipt"></i>Redevance</h3>
        <div class="row g-3">
          <div class="col-md-4">
            <label class="form-label" for="l-cat">Catégorie</label>
            <lr-choix-recherche inputId="l-cat" formControlName="categorie" [options]="optionsCategories()" [source]="sourceCategories" tous="Non classé" placeholder="Rechercher une catégorie…" />
          </div>
          <div class="col-sm-6 col-md-4">
            <label class="form-label" for="l-surf">Surface</label>
            <div class="input-group">
              <input id="l-surf" type="number" min="1" class="form-control" formControlName="surfaceM2" [class.is-invalid]="form.controls.surfaceM2.invalid" />
              <span class="input-group-text">m²</span>
            </div>
          </div>
          <div class="col-sm-6 col-md-4">
            <label class="form-label" for="l-places">Places assises</label>
            <input id="l-places" type="number" min="1" class="form-control" formControlName="nbPlaces" [class.is-invalid]="form.controls.nbPlaces.invalid" />
          </div>
          <div class="col-12">
            <div class="row g-2 lr-options">
              <div class="col-6 col-md-3"><label class="form-check form-switch m-0"><input class="form-check-input" type="checkbox" formControlName="musiqueLive" /><span class="form-check-label">Musique live</span></label></div>
              <div class="col-6 col-md-3"><label class="form-check form-switch m-0"><input class="form-check-input" type="checkbox" formControlName="soirees" /><span class="form-check-label">Soirées</span></label></div>
              <div class="col-6 col-md-3"><label class="form-check form-switch m-0"><input class="form-check-input" type="checkbox" formControlName="ouvertureNuit" /><span class="form-check-label">Ouverture de nuit</span></label></div>
              <div class="col-6 col-md-3"><label class="form-check form-switch m-0"><input class="form-check-input" type="checkbox" formControlName="saisonnier" /><span class="form-check-label">Saisonnier</span></label></div>
            </div>
          </div>
          <div class="col-12">
            <label class="form-label" for="l-bareme">Barème</label>
            <lr-choix-recherche inputId="l-bareme" formControlName="baremeImpose" [options]="optionsBaremes()" tous="Selon le type d'établissement" placeholder="Rechercher un barème…" />
            <div class="form-hint">
              @if (estAdmin) { Imposer un barème remplace celui du type d'établissement pour ce lieu. }
              @else { Seul un administrateur peut imposer un barème. }
              Les avis déjà calculés gardent les caractéristiques connues au moment du calcul.
            </div>
          </div>
        </div>

        <!-- Heures d'ouverture -->
        <div class="d-flex align-items-center lr-section">
          <h3 class="m-0 d-flex align-items-center"><i class="ti ti-clock"></i>Heures d'ouverture</h3>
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
      </form>
    </div>
    <lr-erreur-formulaire [message]="erreur()" (fermer)="erreur.set(null)" />
    <div class="modal-footer">
      <label class="form-check form-switch m-0 me-auto" [formGroup]="form" title="Un lieu inactif n'est plus proposé dans l'appli Android">
        <input class="form-check-input" type="checkbox" formControlName="actif" />
        <span class="form-check-label">Lieu actif</span>
      </label>
      <button type="button" class="btn" (click)="ref.fermer()">Annuler</button>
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
  readonly optionsTypes: Option[] = Object.entries(TYPES_LIEU).map(([id, libelle]) => ({ id, libelle }));
  readonly enCours = signal(false);
  readonly erreur = signal<string | null>(null);
  private readonly http = inject(HttpClient);
  private readonly detruit = inject(DestroyRef);
  readonly quartiers = signal<Suggestion[]>([]);
  readonly carteOuverte = signal(false);
  readonly localisation = signal(false);
  readonly messagePosition = signal<string | null>(null);

  /** Villes actives de la liste gérée, plus la ville actuelle du lieu si elle a été désactivée depuis. */
  readonly optionsVilles = computed<Option[]>(() => {
    const actuelle = this.data?.ville ?? null;
    const villes = this.referentiels.toutes().filter((r) => r.type === 'ville' && (r.actif || r.libelle === actuelle));
    const opts: Option[] = villes.map((r) => ({ id: r.libelle, libelle: r.libelle, detail: r.actif ? null : 'désactivée' }));
    if (actuelle && !opts.some((o) => o.id === actuelle)) opts.unshift({ id: actuelle, libelle: actuelle, detail: 'hors liste' });
    return opts;
  });
  readonly optionsCategories = computed<Option[]>(() =>
    this.referentiels.options('categorie_lieu', this.data?.categorie).map((c) => ({ id: c.code, libelle: c.libelle, detail: c.actif ? c.description : 'désactivée' })),
  );
  readonly sourceVilles = this.referentiels.source('ville', true, 'libelle');
  readonly sourceCategories = this.referentiels.source('categorie_lieu');
  readonly optionsBaremes = computed<Option[]>(() =>
    this.baremes().map((b) => ({ id: b['@id'] ?? `/api/baremes/${b.id}`, libelle: b.nom, detail: b.actif ? null : 'inactif' })),
  );
  readonly form = inject(FormBuilder).group({
    nom: [this.data?.nom ?? '', Validators.required],
    type: [this.data?.type ?? 'bar'],
    ville: [this.data?.ville ?? (null as string | null)],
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
    void this.chargerQuartiers(this.form.controls.ville.value);
    this.form.controls.ville.valueChanges.pipe(takeUntilDestroyed(this.detruit)).subscribe((v) => void this.chargerQuartiers(v));
    // Lieu sans position : la carte s'ouvre d'office pour inviter à le placer.
    if (this.data && (this.data.latitude == null || this.data.longitude == null)) this.carteOuverte.set(true);
  }

  /** Quartiers déjà saisis (dans la ville choisie, sinon partout), les plus fréquents d'abord. */
  private async chargerQuartiers(ville: string | null): Promise<void> {
    try {
      const r = await firstValueFrom(this.http.get<{ quartier: string; nbLieux: number }[]>('/api/quartiers', { params: ville ? { ville } : {} }));
      this.quartiers.set(r.map((q) => ({ valeur: q.quartier, detail: q.nbLieux > 1 ? `${q.nbLieux} lieux` : '1 lieu' })));
    } catch {
      this.quartiers.set([]);
    }
  }

  nombre(x: unknown): number | null {
    return x === null || x === undefined || x === '' || Number.isNaN(Number(x)) ? null : Number(x);
  }

  positionChoisie(p: { latitude: number; longitude: number }): void {
    this.form.patchValue(p);
    this.form.markAsDirty();
    this.messagePosition.set(null);
  }

  /** Coller « 0.4162, 9.4673 » (copié depuis Google Maps) dans la latitude ou la longitude remplit les deux. */
  collerCoordonnees(e: ClipboardEvent): void {
    const m = (e.clipboardData?.getData('text') ?? '').trim().match(/^(-?\d{1,2}(?:[.,]\d+)?)\s*[,;\s]\s*(-?\d{1,3}(?:[.,]\d+)?)$/);
    if (!m) return;
    const lat = Number(m[1].replace(',', '.')), lng = Number(m[2].replace(',', '.'));
    if (Math.abs(lat) > 90 || Math.abs(lng) > 180) return;
    e.preventDefault();
    this.positionChoisie({ latitude: +lat.toFixed(6), longitude: +lng.toFixed(6) });
  }

  maPosition(): void {
    this.messagePosition.set(null);
    // Les navigateurs ne donnent la position qu'aux sites en HTTPS (ou localhost).
    if (!window.isSecureContext || !navigator.geolocation) {
      this.messagePosition.set(
        'Le navigateur ne donne la position de l\'appareil qu\'aux sites en HTTPS. Placez le lieu sur la carte, ou collez « latitude, longitude » copiées depuis Google Maps.',
      );
      this.carteOuverte.set(true);
      return;
    }
    this.localisation.set(true);
    navigator.geolocation.getCurrentPosition(
      (p) => {
        this.localisation.set(false);
        this.positionChoisie({ latitude: +p.coords.latitude.toFixed(6), longitude: +p.coords.longitude.toFixed(6) });
        if (p.coords.accuracy > 100) this.messagePosition.set(`Position approximative (à ${Math.round(p.coords.accuracy)} m près) : vérifiez-la sur la carte.`);
        if (p.coords.accuracy > 100) this.carteOuverte.set(true);
      },
      (err) => {
        this.localisation.set(false);
        this.messagePosition.set(
          err.code === err.PERMISSION_DENIED
            ? 'Accès à la position refusé par le navigateur. Autorisez-le dans les réglages du site, ou placez le lieu sur la carte.'
            : 'Position introuvable pour le moment. Placez le lieu sur la carte.',
        );
        this.carteOuverte.set(true);
      },
      { enableHighAccuracy: true, timeout: 15000, maximumAge: 60000 },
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
  imports: [FormsModule, PaginationComponent, RouterLink, ChoixRechercheComponent],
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
                <lr-choix-recherche ariaLabel="Type de lieu" [options]="optionsTypes" tous="Tous les types" placeholder="Rechercher un type…" [(ngModel)]="type" (ngModelChange)="page = 0; charger()" />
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
  readonly optionsTypes = optionsDe(TYPES_LIEU);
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
