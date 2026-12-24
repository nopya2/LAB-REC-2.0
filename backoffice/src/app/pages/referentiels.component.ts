import { Component, OnInit, computed, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { ActivatedRoute, Router } from '@angular/router';
import { ApiService } from '../core/api.service';
import { messageErreur } from '../core/auth.interceptor';
import { Referentiel, TYPES_REFERENTIEL, TypeReferentiel } from '../core/models';
import { Referentiels } from '../core/referentiels.service';
import { DONNEES_DIALOGUE, Dialogue, DialogueRef, EnteteDialogueComponent } from '../ui/dialogue';
import { Toasts } from '../ui/toasts';
import { ErreurFormulaireComponent } from '../ui/erreur-formulaire.component';

/** Création ou modification d'une valeur. Le code se choisit à la création et ne change plus. */
@Component({
  selector: 'lr-referentiel-dialog',
  standalone: true,
  imports: [ErreurFormulaireComponent, FormsModule, EnteteDialogueComponent],
  template: `
    <lr-entete-dialogue [titre]="data.valeur ? 'Modifier « ' + data.valeur.libelle + ' »' : 'Nouvelle valeur — ' + liste" />
    <div class="modal-body">
      <form id="form-ref" (ngSubmit)="enregistrer()" #f="ngForm">
        <div class="row g-3">
          <div class="col-md-4">
            <label class="form-label required" for="r-code">Code</label>
            <input id="r-code" name="code" class="form-control font-monospace" [(ngModel)]="code" required maxlength="20" pattern="[A-Za-z0-9_\\-]{1,20}"
                   [readonly]="!!data.valeur" [attr.aria-describedby]="'r-code-aide'" />
            <div id="r-code-aide" class="form-hint">{{ data.valeur ? 'Le code ne change pas : les fiches le conservent.' : 'Lettres sans accent, chiffres, « _ » ou « - ». Définitif.' }}</div>
          </div>
          <div class="col-md-8">
            <label class="form-label required" for="r-lib">Libellé</label>
            <input id="r-lib" name="libelle" class="form-control" [(ngModel)]="libelle" required maxlength="120" />
          </div>
          <div class="col-12">
            <label class="form-label" for="r-desc">Description</label>
            <textarea id="r-desc" name="description" class="form-control" rows="2" [(ngModel)]="description" maxlength="2000"></textarea>
          </div>
          <div class="col-md-4">
            <label class="form-label" for="r-ordre">Ordre d'affichage</label>
            <input id="r-ordre" name="ordre" type="number" min="0" max="9999" class="form-control" [(ngModel)]="ordre" />
          </div>
          <div class="col-md-8 d-flex align-items-end">
            <label class="form-check form-switch mb-2">
              <input class="form-check-input" type="checkbox" name="actif" [(ngModel)]="actif" />
              <span class="form-check-label">Active (proposée dans les formulaires)</span>
            </label>
          </div>
        </div>
      </form>
    </div>
    <lr-erreur-formulaire [message]="erreur()" (fermer)="erreur.set(null)" />
    <div class="modal-footer">
      <button type="button" class="btn me-auto" (click)="ref.fermer()">Annuler</button>
      <button type="submit" form="form-ref" class="btn btn-primary" [disabled]="!f.valid || enCours()">Enregistrer</button>
    </div>
  `,
})
export class ReferentielDialogComponent {
  readonly data = inject(DONNEES_DIALOGUE) as { type: TypeReferentiel; valeur: Referentiel | null; ordre: number };
  readonly ref = inject(DialogueRef<boolean>);
  private readonly api = inject(ApiService);
  readonly liste = TYPES_REFERENTIEL[this.data.type].libelle.toLowerCase();
  readonly enCours = signal(false);
  readonly erreur = signal<string | null>(null);

  code = this.data.valeur?.code ?? '';
  libelle = this.data.valeur?.libelle ?? '';
  description = this.data.valeur?.description ?? '';
  ordre = this.data.valeur?.ordre ?? this.data.ordre;
  actif = this.data.valeur?.actif ?? true;

  async enregistrer(): Promise<void> {
    this.enCours.set(true);
    this.erreur.set(null);
    const corps = { libelle: this.libelle.trim(), description: this.description.trim() || null, ordre: Number(this.ordre) || 0, actif: this.actif };
    try {
      if (this.data.valeur) {
        await this.api.modifier('referentiels', this.data.valeur.id, corps);
      } else {
        await this.api.creer('referentiels', { ...corps, type: this.data.type, code: this.code.trim() });
      }
      this.ref.fermer(true);
    } catch (e) {
      this.erreur.set(messageErreur(e));
    } finally {
      this.enCours.set(false);
    }
  }
}

/** Administration › Référentiels : les listes de valeurs proposées dans les fiches (lieux, œuvres). */
@Component({
  selector: 'lr-referentiels',
  standalone: true,
  imports: [FormsModule],
  template: `
    <div class="page-header d-print-none">
      <div class="container-xl">
        <div class="row g-2 align-items-center">
          <div class="col">
            <div class="page-pretitle">Administration</div>
            <h2 class="page-title">Référentiels</h2>
          </div>
          <div class="col-auto ms-auto">
            <button class="btn btn-primary" (click)="ouvrir(null)"><i class="ti ti-plus icon"></i>Nouvelle valeur</button>
          </div>
        </div>
      </div>
    </div>

    <div class="page-body">
      <div class="container-xl">
        <div class="card">
          <div class="card-header">
            <ul class="nav nav-tabs card-header-tabs" role="tablist">
              @for (t of types; track t[0]) {
                <li class="nav-item" role="presentation">
                  <button type="button" class="nav-link" role="tab" [class.active]="type() === t[0]" [attr.aria-selected]="type() === t[0]" (click)="choisir(t[0])">
                    <i class="ti me-2" [class]="t[1].icone"></i>{{ t[1].libelle }}
                    <span class="badge bg-secondary-lt ms-2">{{ compte(t[0]) }}</span>
                  </button>
                </li>
              }
            </ul>
          </div>
          <div class="card-body border-bottom py-2 text-secondary small">
            {{ aide() }} Une valeur déjà utilisée ne peut pas être supprimée : désactivez-la, elle ne sera plus proposée mais restera affichée sur les fiches qui l'ont.
          </div>
          <div class="table-responsive">
            <table class="table table-vcenter card-table">
              <thead><tr><th class="w-1">Ordre</th><th>Code</th><th>Libellé</th><th>Description</th><th>État</th><th></th></tr></thead>
              <tbody>
                @for (r of valeurs(); track r.id) {
                  <tr [class.text-secondary]="!r.actif">
                    <td class="text-secondary">{{ r.ordre }}</td>
                    <td><code>{{ r.code }}</code></td>
                    <td class="fw-medium">{{ r.libelle }}</td>
                    <td class="small text-wrap" style="max-width: 24rem">{{ r.description ?? '' }}</td>
                    <td>
                      @if (r.actif) { <span class="badge bg-green-lt"><i class="ti ti-circle-check me-1"></i>Active</span> }
                      @else { <span class="badge bg-secondary-lt"><i class="ti ti-circle-off me-1"></i>Désactivée</span> }
                    </td>
                    <td class="actions">
                      <div class="btn-list flex-nowrap justify-content-end">
                        <button class="btn btn-icon btn-ghost-secondary" (click)="basculer(r)" [title]="r.actif ? 'Désactiver' : 'Réactiver'" [attr.aria-label]="r.actif ? 'Désactiver' : 'Réactiver'">
                          <i class="ti icon" [class]="r.actif ? 'ti-eye-off' : 'ti-eye'"></i>
                        </button>
                        <button class="btn btn-icon btn-ghost-secondary" (click)="ouvrir(r)" title="Modifier" aria-label="Modifier"><i class="ti ti-edit icon"></i></button>
                        <button class="btn btn-icon btn-ghost-danger" (click)="supprimer(r)" title="Supprimer" aria-label="Supprimer"><i class="ti ti-trash icon"></i></button>
                      </div>
                    </td>
                  </tr>
                } @empty {
                  <tr><td colspan="6"><div class="empty py-4"><div class="empty-icon"><i class="ti ti-list icon"></i></div><p class="empty-title">Liste vide</p><p class="empty-subtitle text-secondary">Ajoutez la première valeur avec « Nouvelle valeur ».</p></div></td></tr>
                }
              </tbody>
            </table>
          </div>
        </div>
      </div>
    </div>
  `,
})
export class ReferentielsComponent implements OnInit {
  private readonly api = inject(ApiService);
  private readonly dialogue = inject(Dialogue);
  private readonly toasts = inject(Toasts);
  private readonly referentiels = inject(Referentiels);
  private readonly route = inject(ActivatedRoute);
  private readonly router = inject(Router);

  readonly types = Object.entries(TYPES_REFERENTIEL) as [TypeReferentiel, (typeof TYPES_REFERENTIEL)[TypeReferentiel]][];
  readonly type = signal<TypeReferentiel>('categorie_lieu');
  readonly valeurs = computed(() => this.referentiels.toutes().filter((r) => r.type === this.type()));
  readonly aide = computed(() => TYPES_REFERENTIEL[this.type()].aide);

  ngOnInit(): void {
    const t = this.route.snapshot.queryParamMap.get('type') as TypeReferentiel | null;
    if (t && t in TYPES_REFERENTIEL) this.type.set(t);
    void this.referentiels.charger(true);
  }

  choisir(t: TypeReferentiel): void {
    this.type.set(t);
    void this.router.navigate([], { relativeTo: this.route, queryParams: { type: t }, replaceUrl: true });
  }

  compte(t: TypeReferentiel): number {
    return this.referentiels.toutes().filter((r) => r.type === t).length;
  }

  async ouvrir(r: Referentiel | null): Promise<void> {
    const ordre = Math.max(0, ...this.valeurs().map((v) => v.ordre)) + 1;
    if (await this.dialogue.ouvrir<boolean>(ReferentielDialogComponent, { type: this.type(), valeur: r, ordre })) {
      this.toasts.succes(r ? 'Valeur modifiée.' : 'Valeur ajoutée.');
      await this.referentiels.charger(true);
    }
  }

  async basculer(r: Referentiel): Promise<void> {
    try {
      await this.api.modifier('referentiels', r.id, { actif: !r.actif });
      this.toasts.succes(r.actif ? `« ${r.libelle} » n'est plus proposée.` : `« ${r.libelle} » est de nouveau proposée.`);
      await this.referentiels.charger(true);
    } catch (e) {
      this.toasts.erreur(e);
    }
  }

  async supprimer(r: Referentiel): Promise<void> {
    if (!(await this.dialogue.confirmer(`Supprimer « ${r.libelle} » ?`, 'Possible seulement si aucune fiche ne l\'utilise. Sinon, désactivez-la.'))) return;
    try {
      await this.api.supprimer('referentiels', r.id);
      this.toasts.succes(`« ${r.libelle} » a été supprimée.`);
      await this.referentiels.charger(true);
    } catch (e) {
      this.toasts.erreur(e);
    }
  }
}
