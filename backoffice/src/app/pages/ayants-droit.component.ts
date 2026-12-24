import { Component, OnInit, inject, signal } from '@angular/core';
import { FormBuilder, FormsModule, ReactiveFormsModule, Validators } from '@angular/forms';
import { RouterLink } from '@angular/router';
import { ApiService } from '../core/api.service';
import { AuthService } from '../core/auth.service';
import { messageErreur } from '../core/auth.interceptor';
import { AyantDroit } from '../core/models';
import { ChoixRechercheComponent, optionsDe } from '../ui/choix-recherche.component';
import { DONNEES_DIALOGUE, Dialogue, DialogueRef, EnteteDialogueComponent } from '../ui/dialogue';
import { Page, PaginationComponent } from '../ui/pagination.component';
import { Toasts } from '../ui/toasts';
import { ErreurFormulaireComponent } from '../ui/erreur-formulaire.component';

@Component({
  selector: 'lr-ayant-droit-dialog',
  standalone: true,
  imports: [ErreurFormulaireComponent, ReactiveFormsModule, EnteteDialogueComponent, ChoixRechercheComponent],
  template: `
    <lr-entete-dialogue [titre]="data ? 'Modifier l\\'ayant droit' : 'Nouvel ayant droit'" />
    <div class="modal-body">
      <form [formGroup]="form" (ngSubmit)="enregistrer()" id="form-ayant">
        <div class="row g-3">
          <div class="col-md-8">
            <label class="form-label required" for="a-nom">Nom</label>
            <input id="a-nom" class="form-control" formControlName="nom" [class.is-invalid]="form.controls.nom.invalid && form.controls.nom.touched" />
            <div class="invalid-feedback">Le nom est obligatoire.</div>
          </div>
          <div class="col-md-4">
            <label class="form-label" for="a-nature">Nature</label>
            <lr-choix-recherche inputId="a-nature" formControlName="nature" [options]="optionsNature" [vide]="false" />
          </div>
          <div class="col-md-6">
            <label class="form-label" for="a-ipi">Code IPI</label>
            <input id="a-ipi" class="form-control" formControlName="codeIpi" placeholder="00512345678" />
            <div class="form-hint">Identifiant international des créateurs et éditeurs (facultatif).</div>
          </div>
          <div class="col-md-6">
            <label class="form-label" for="a-momo">Numéro mobile money</label>
            <input id="a-momo" class="form-control" formControlName="numeroMobileMoney" placeholder="+241 06 …" />
            <div class="form-hint">Pour le versement des reversements.</div>
          </div>
          <div class="col-md-6">
            <label class="form-label" for="a-tel">Téléphone</label>
            <input id="a-tel" class="form-control" formControlName="telephone" />
          </div>
          <div class="col-md-6">
            <label class="form-label" for="a-mail">E-mail</label>
            <input id="a-mail" type="email" class="form-control" formControlName="email" />
          </div>
          <div class="col-12">
            <label class="form-check form-switch m-0">
              <input class="form-check-input" type="checkbox" formControlName="actif" />
              <span class="form-check-label">Actif (proposé dans les clés de répartition)</span>
            </label>
          </div>
        </div>
      </form>
    </div>
    <lr-erreur-formulaire [message]="erreur()" (fermer)="erreur.set(null)" />
    <div class="modal-footer">
      <button type="button" class="btn me-auto" (click)="ref.fermer()">Annuler</button>
      <button type="submit" form="form-ayant" class="btn btn-primary" [disabled]="form.invalid || enCours()">Enregistrer</button>
    </div>
  `,
})
export class AyantDroitDialogComponent {
  readonly data = inject(DONNEES_DIALOGUE) as AyantDroit | null;
  readonly ref = inject(DialogueRef<boolean>);
  private readonly api = inject(ApiService);
  readonly enCours = signal(false);
  readonly erreur = signal<string | null>(null);
  readonly optionsNature = optionsDe([['personne', 'Personne'], ['societe', 'Société']]);
  readonly form = inject(FormBuilder).group({
    nom: [this.data?.nom ?? '', Validators.required],
    nature: [this.data?.nature ?? 'personne'],
    codeIpi: [this.data?.codeIpi ?? ''],
    numeroMobileMoney: [this.data?.numeroMobileMoney ?? ''],
    telephone: [this.data?.telephone ?? ''],
    email: [this.data?.email ?? '', Validators.email],
    actif: [this.data?.actif ?? true],
  });

  async enregistrer(): Promise<void> {
    if (this.form.invalid) {
      this.form.markAllAsTouched();
      return;
    }
    this.enCours.set(true);
    const v = this.form.getRawValue();
    const vide = (x: string | null) => (x ? x : null);
    const corps = { ...v, codeIpi: vide(v.codeIpi), numeroMobileMoney: vide(v.numeroMobileMoney), telephone: vide(v.telephone), email: vide(v.email) };
    try {
      if (this.data) await this.api.modifier('ayants_droit', this.data.id, corps);
      else await this.api.creer('ayants_droit', corps);
      this.ref.fermer(true);
    } catch (e) {
      this.erreur.set(messageErreur(e));
    } finally {
      this.enCours.set(false);
    }
  }
}

/** Ayants droit : auteurs, compositeurs, éditeurs, interprètes, producteurs (personnes ou sociétés). */
@Component({
  selector: 'lr-ayants-droit',
  standalone: true,
  imports: [FormsModule, RouterLink, PaginationComponent, ChoixRechercheComponent],
  template: `
    <div class="page-header d-print-none">
      <div class="container-xl">
        <div class="row g-2 align-items-center">
          <div class="col">
            <div class="page-pretitle">Catalogue</div>
            <h2 class="page-title">Ayants droit</h2>
          </div>
          <div class="col-auto ms-auto btn-list">
            <a routerLink="/cles" class="btn"><i class="ti ti-chart-pie icon"></i>Clés de répartition</a>
            @if (auth.estAdmin()) {
              <button class="btn btn-primary" (click)="ouvrir(null)"><i class="ti ti-plus icon"></i>Nouvel ayant droit</button>
            }
          </div>
        </div>
      </div>
    </div>
    <div class="page-body">
      <div class="container-xl">
        <div class="card">
          <div class="card-body border-bottom py-3">
            <div class="row g-2">
              <div class="col-md-5">
                <div class="input-icon">
                  <span class="input-icon-addon"><i class="ti ti-search icon"></i></span>
                  <input class="form-control" placeholder="Nom…" [(ngModel)]="nom" (input)="rechercher()" aria-label="Rechercher un ayant droit" />
                </div>
              </div>
              <div class="col-md-3">
                <lr-choix-recherche ariaLabel="Nature" [options]="optionsNatures" tous="Personnes et sociétés" [(ngModel)]="nature" (ngModelChange)="page = 0; charger()" />
              </div>
            </div>
          </div>
          @if (chargement()) { <div class="progress progress-sm lr-chargement"><div class="progress-bar progress-bar-indeterminate"></div></div> }
          <div class="table-responsive">
            <table class="table table-vcenter card-table">
              <thead><tr><th>Nom</th><th>Code IPI</th><th>Contact</th><th>Mobile money</th><th>État</th><th></th></tr></thead>
              <tbody>
                @for (a of liste(); track a.id) {
                  <tr>
                    <td>
                      <div class="d-flex align-items-center">
                        <span class="avatar avatar-sm me-2" [class.bg-primary-lt]="a.nature === 'personne'" [class.bg-orange-lt]="a.nature === 'societe'">
                          <i class="ti icon" [class.ti-user]="a.nature === 'personne'" [class.ti-building]="a.nature === 'societe'"></i>
                        </span>
                        <div><div class="fw-medium">{{ a.nom }}</div><div class="text-secondary small">{{ a.nature === 'societe' ? 'Société' : 'Personne' }}</div></div>
                      </div>
                    </td>
                    <td class="text-secondary">{{ a.codeIpi ?? '—' }}</td>
                    <td>{{ a.telephone ?? '' }}<div class="text-secondary small">{{ a.email ?? '' }}</div></td>
                    <td>{{ a.numeroMobileMoney ?? '—' }}</td>
                    <td>@if (a.actif) { <span class="badge bg-green-lt">Actif</span> } @else { <span class="badge bg-secondary-lt">Inactif</span> }</td>
                    <td class="actions">
                      @if (auth.estAdmin()) {
                        <div class="btn-list flex-nowrap justify-content-end">
                          <button class="btn btn-icon btn-ghost-secondary" (click)="ouvrir(a)" title="Modifier" aria-label="Modifier"><i class="ti ti-edit icon"></i></button>
                          <button class="btn btn-icon btn-ghost-danger" (click)="supprimer(a)" title="Supprimer" aria-label="Supprimer"><i class="ti ti-trash icon"></i></button>
                        </div>
                      }
                    </td>
                  </tr>
                } @empty {
                  @if (!chargement()) {
                    <tr><td colspan="6"><div class="empty py-4"><div class="empty-icon"><i class="ti ti-id-badge-2 icon"></i></div><p class="empty-title">Aucun ayant droit</p></div></td></tr>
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
export class AyantsDroitComponent implements OnInit {
  private readonly api = inject(ApiService);
  private readonly dialogue = inject(Dialogue);
  private readonly toasts = inject(Toasts);
  readonly auth = inject(AuthService);
  readonly liste = signal<AyantDroit[]>([]);
  readonly total = signal(0);
  readonly chargement = signal(false);
  nom = '';
  nature: string | null = null;
  readonly optionsNatures = optionsDe([['personne', 'Personnes'], ['societe', 'Sociétés']]);
  page = 0;
  taille = 20;
  private minuteur?: ReturnType<typeof setTimeout>;

  ngOnInit(): void {
    this.charger();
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
      const p = await this.api.liste<AyantDroit>('ayants_droit', { page: this.page + 1, itemsPerPage: this.taille, nom: this.nom, nature: this.nature });
      this.liste.set(p.items);
      this.total.set(p.total);
    } catch (e) {
      this.toasts.erreur(e);
    } finally {
      this.chargement.set(false);
    }
  }

  async ouvrir(a: AyantDroit | null): Promise<void> {
    if (await this.dialogue.ouvrir<boolean>(AyantDroitDialogComponent, a, 'lg')) {
      this.toasts.succes(a ? 'Ayant droit modifié.' : 'Ayant droit créé.');
      this.charger();
    }
  }

  async supprimer(a: AyantDroit): Promise<void> {
    if (!(await this.dialogue.confirmer(`Supprimer « ${a.nom} » ?`, 'Impossible s\'il figure dans des clés de répartition ou des reversements : désactivez-le plutôt.'))) {
      return;
    }
    try {
      await this.api.supprimer('ayants_droit', a.id);
      this.toasts.succes(`« ${a.nom} » a été supprimé.`);
      this.charger();
    } catch (e) {
      this.toasts.erreur(e);
    }
  }
}
