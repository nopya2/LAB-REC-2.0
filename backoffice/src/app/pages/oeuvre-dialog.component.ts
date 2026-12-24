import { Component, computed, inject, signal } from '@angular/core';
import { toSignal } from '@angular/core/rxjs-interop';
import { DecimalPipe } from '@angular/common';
import { FormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { HttpEventType } from '@angular/common/http';
import { ApiService } from '../core/api.service';
import { messageErreur } from '../core/auth.interceptor';
import { Router } from '@angular/router';
import { ORIGINES, Oeuvre, Origine, ROLES_AYANT_DROIT } from '../core/models';
import { Referentiels } from '../core/referentiels.service';
import { DONNEES_DIALOGUE, DialogueRef, EnteteDialogueComponent } from '../ui/dialogue';
import { ChoixRechercheComponent, optionsDe } from '../ui/choix-recherche.component';
import { ErreurFormulaireComponent } from '../ui/erreur-formulaire.component';

/** Création / modification d'une œuvre, et dépôt de son fichier audio (indexation asynchrone). */
@Component({
  selector: 'lr-oeuvre-dialog',
  standalone: true,
  imports: [ErreurFormulaireComponent, ReactiveFormsModule, DecimalPipe, EnteteDialogueComponent, ChoixRechercheComponent],
  template: `
    <lr-entete-dialogue [titre]="data ? 'Modifier l\\'œuvre' : 'Nouvelle œuvre'" />
    <div class="modal-body">
      <form [formGroup]="form" (ngSubmit)="enregistrer()" id="form-oeuvre">
        <div class="row g-3">
          <div class="col-md-6">
            <label class="form-label required" for="o-titre">Titre</label>
            <input id="o-titre" class="form-control" formControlName="titre" [class.is-invalid]="invalide('titre')" />
            <div class="invalid-feedback">Le titre est obligatoire.</div>
          </div>
          <div class="col-md-6">
            <label class="form-label required" for="o-artiste">Artiste</label>
            <input id="o-artiste" class="form-control" formControlName="artiste" [class.is-invalid]="invalide('artiste')" />
            <div class="invalid-feedback">L'artiste est obligatoire.</div>
          </div>
          <div class="col-md-6">
            <label class="form-label" for="o-album">Album</label>
            <input id="o-album" class="form-control" formControlName="album" />
          </div>
          <div class="col-md-6">
            <label class="form-label" for="o-isrc">ISRC</label>
            <input id="o-isrc" class="form-control" formControlName="isrc" placeholder="GA-XXX-26-00001" [class.is-invalid]="invalide('isrc')" />
            <div class="form-hint">12 caractères, tirets facultatifs ; « GA » pour un enregistrement gabonais.</div>
            <div class="invalid-feedback">Format attendu : 2 lettres, 3 caractères, 2 chiffres, 5 chiffres.</div>
          </div>
        </div>

        <div class="hr-text">Classement du répertoire</div>
        <div class="row g-3">
          <div class="col-md-4">
            <label class="form-label" for="o-origine">Origine</label>
            <lr-choix-recherche inputId="o-origine" formControlName="origine" [options]="optionsOrigines" tous="Non renseignée" />
            <div id="o-origine-aide" class="form-hint">National : artiste ou production gabonaise.@if (suggestionNational()) { <a href="" (click)="$event.preventDefault(); form.patchValue({ origine: 'national' })"> ISRC « GA » : choisir National</a> }</div>
          </div>
          <div class="col-md-4">
            <label class="form-label" for="o-genre">Genre</label>
            <lr-choix-recherche inputId="o-genre" formControlName="genre" [options]="genres()" [source]="sourceGenres" tous="Non renseigné" placeholder="Rechercher un genre…" />
          </div>
          <div class="col-md-4">
            <label class="form-label" for="o-langue">Langue</label>
            <lr-choix-recherche inputId="o-langue" formControlName="langue" [options]="langues()" [source]="sourceLangues" tous="Non renseignée" placeholder="Rechercher une langue…" />
          </div>
        </div>

        <div class="hr-text">Ayants droit et clés de répartition</div>
        @if (data?.ayantsDroit?.length) {
          <div class="d-flex flex-wrap gap-2 mb-2">
            @for (a of data!.ayantsDroit; track a.id) {
              <span class="badge bg-secondary-lt">{{ a.nom }} · {{ roles[a.role] }} · {{ a.part }} %</span>
            }
          </div>
        } @else {
          <p class="text-secondary mb-2">Aucune clé de répartition.</p>
        }
        @if (data && !data.clesCompletes) {
          <div class="text-orange small mb-2"><i class="ti ti-alert-triangle me-1"></i>Clés incomplètes : les sommes revenant à cette œuvre restent sur le compte d'attente.</div>
        }
        @if (data) {
          <button type="button" class="btn btn-sm" (click)="gererCles()"><i class="ti ti-chart-pie icon"></i>Gérer les clés</button>
        } @else {
          <div class="form-hint">Les ayants droit et leurs parts se renseignent dans « Clés », une fois l'œuvre créée.</div>
        }

        <div class="hr-text">Fichier audio</div>
        @if (data?.nomFichierOriginal) {
          <p class="mb-2"><i class="ti ti-file-music me-1"></i>{{ data!.nomFichierOriginal }} — <span class="text-secondary">{{ data!.nbEmpreintes | number }} empreintes</span></p>
        }
        <input type="file" class="form-control" accept="audio/*,video/*,.mp3,.wav,.m4a,.ogg,.flac,.mp4,.mov,.mkv,.webm" (change)="choisirFichier($event)" aria-label="Fichier audio ou vidéo" />
        <div class="form-hint">
          Audio (MP3, WAV, M4A, OGG, FLAC…, 60 Mo maximum) ou vidéo (MP4, MOV, MKV, WEBM…, 200 Mo maximum). Seul le son d'une vidéo est
          conservé. Les empreintes sont calculées en arrière-plan après l'enregistrement.
        </div>
        @if (progression() !== null) {
          <div class="progress mt-2"><div class="progress-bar" [style.width.%]="progression()" role="progressbar" [attr.aria-valuenow]="progression()"></div></div>
        }
      </form>
    </div>
    <lr-erreur-formulaire [message]="erreur()" (fermer)="erreur.set(null)" />
    <div class="modal-footer">
      <button type="button" class="btn me-auto" (click)="ref.fermer()" [disabled]="enCours()">Annuler</button>
      <button type="submit" form="form-oeuvre" class="btn btn-primary" [disabled]="form.invalid || enCours()">
        @if (enCours()) { <span class="spinner-border spinner-border-sm me-2"></span> }
        Enregistrer
      </button>
    </div>
  `,
})
export class OeuvreDialogComponent {
  readonly data = inject(DONNEES_DIALOGUE) as Oeuvre | null;
  readonly ref = inject(DialogueRef<boolean>);
  private readonly api = inject(ApiService);
  private readonly fb = inject(FormBuilder);
  private readonly router = inject(Router);
  readonly roles = ROLES_AYANT_DROIT;
  readonly enCours = signal(false);
  readonly erreur = signal<string | null>(null);
  readonly progression = signal<number | null>(null);
  private fichier: File | null = null;

  readonly form = this.fb.group({
    titre: [this.data?.titre ?? '', Validators.required],
    artiste: [this.data?.artiste ?? '', Validators.required],
    album: [this.data?.album ?? ''],
    isrc: [this.data?.isrc ?? '', Validators.pattern(/^[A-Za-z]{2}-?[A-Za-z0-9]{3}-?\d{2}-?\d{5}$/)],
    origine: [this.data?.origine ?? (null as Origine | null)],
    genre: [this.data?.genre ?? (null as string | null)],
    langue: [this.data?.langue ?? (null as string | null)],
  });
  readonly referentiels = inject(Referentiels);
  readonly optionsOrigines = optionsDe(ORIGINES);
  /** Genres et langues : libellés de toutes les valeurs ; la recherche (serveur) ne propose que les actives. */
  readonly genres = this.referentiels.choix('genre_musical');
  readonly langues = this.referentiels.choix('langue');
  readonly sourceGenres = this.referentiels.source('genre_musical');
  readonly sourceLangues = this.referentiels.source('langue');
  private readonly valeurs = toSignal(this.form.valueChanges, { initialValue: this.form.getRawValue() });
  readonly suggestionNational = computed(() => {
    const v = this.valeurs();
    return !v.origine && /^GA/i.test(v.isrc ?? '');
  });

  constructor() {
    void this.referentiels.charger();
  }

  invalide(champ: string): boolean {
    const c = this.form.get(champ);
    return !!c && c.invalid && (c.touched || c.dirty);
  }

  gererCles(): void {
    this.ref.fermer(false);
    this.router.navigate(['/cles'], { queryParams: { oeuvre: this.data!.id } });
  }

  choisirFichier(ev: Event): void {
    this.fichier = (ev.target as HTMLInputElement).files?.[0] ?? null;
  }

  async enregistrer(): Promise<void> {
    if (this.form.invalid) {
      this.form.markAllAsTouched();
      return;
    }
    this.enCours.set(true);
    this.erreur.set(null);
    const v = this.form.getRawValue();
    const corps = {
      titre: v.titre,
      artiste: v.artiste,
      album: v.album || null,
      isrc: v.isrc || null,
      origine: v.origine,
      genre: v.genre,
      langue: v.langue,
    };
    try {
      const o = this.data ? await this.api.modifier<Oeuvre>('oeuvres', this.data.id, corps) : await this.api.creer<Oeuvre>('oeuvres', corps);
      if (this.fichier) {
        await this.deposer(o.id, this.fichier);
      }
      this.ref.fermer(true);
    } catch (e) {
      this.erreur.set(messageErreur(e));
    } finally {
      this.enCours.set(false);
      this.progression.set(null);
    }
  }

  private deposer(id: number, f: File): Promise<void> {
    return new Promise((ok, ko) => {
      this.progression.set(0);
      this.api.deposerAudio(id, f).subscribe({
        next: (ev) => {
          if (ev.type === HttpEventType.UploadProgress && ev.total) {
            this.progression.set((100 * ev.loaded) / ev.total);
          }
        },
        error: ko,
        complete: () => ok(),
      });
    });
  }
}
