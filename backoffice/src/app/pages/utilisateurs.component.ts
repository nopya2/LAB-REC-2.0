import { Component, OnInit, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { ApiService } from '../core/api.service';
import { AuthService } from '../core/auth.service';
import { messageErreur } from '../core/auth.interceptor';
import { Utilisateur } from '../core/models';
import { DONNEES_DIALOGUE, Dialogue, DialogueRef, EnteteDialogueComponent } from '../ui/dialogue';
import { Toasts } from '../ui/toasts';
import { ErreurFormulaireComponent } from '../ui/erreur-formulaire.component';

@Component({
  selector: 'lr-utilisateur-dialog',
  standalone: true,
  imports: [ErreurFormulaireComponent, FormsModule, EnteteDialogueComponent],
  template: `
    <lr-entete-dialogue [titre]="data ? 'Modifier l\\'utilisateur' : 'Nouvel utilisateur'" />
    <div class="modal-body">
      <div class="mb-3">
        <label class="form-label required" for="u-nom">Nom</label>
        <input id="u-nom" class="form-control" [(ngModel)]="nom" required />
      </div>
      <div class="mb-3">
        <label class="form-label required" for="u-email">E-mail</label>
        <input id="u-email" type="email" class="form-control" [(ngModel)]="email" required />
      </div>
      <div class="mb-3">
        <div class="form-label">Rôle</div>
        <div class="form-selectgroup form-selectgroup-boxes d-flex flex-column gap-2">
          @for (r of roles; track r.valeur) {
            <label class="form-selectgroup-item flex-fill">
              <input type="radio" name="role" class="form-selectgroup-input" [value]="r.valeur" [(ngModel)]="role" />
              <div class="form-selectgroup-label d-flex align-items-center p-3">
                <div class="me-3"><span class="form-selectgroup-check"></span></div>
                <div class="text-start">
                  <div class="fw-medium">{{ r.libelle }}</div>
                  <div class="text-secondary small">{{ r.detail }}</div>
                </div>
              </div>
            </label>
          }
        </div>
      </div>
      <div class="mb-0">
        <label class="form-label" [class.required]="!data" for="u-mdp">{{ data ? 'Nouveau mot de passe (facultatif)' : 'Mot de passe' }}</label>
        <input id="u-mdp" type="password" class="form-control" [(ngModel)]="motDePasse" autocomplete="new-password" />
        <div class="form-hint">8 caractères minimum.</div>
      </div>
    </div>
    <lr-erreur-formulaire [message]="erreur()" (fermer)="erreur.set(null)" />
    <div class="modal-footer">
      <button type="button" class="btn me-auto" (click)="ref.fermer()">Annuler</button>
      <button type="button" class="btn btn-primary" (click)="enregistrer()" [disabled]="!nom || !email || (!data && motDePasse.length < 8) || (motDePasse.length > 0 && motDePasse.length < 8)">Enregistrer</button>
    </div>
  `,
})
export class UtilisateurDialogComponent {
  readonly data = inject(DONNEES_DIALOGUE) as Utilisateur | null;
  readonly ref = inject(DialogueRef<boolean>);
  private readonly api = inject(ApiService);
  readonly erreur = signal<string | null>(null);
  readonly roles = [
    { valeur: 'ROLE_AGENT', libelle: 'Agent', detail: 'Écoute avec l\'appli, gestion des lieux, consultation et exports.' },
    { valeur: 'ROLE_ADMIN', libelle: 'Administrateur', detail: 'Tout, dont le catalogue, les appareils, les utilisateurs et les réglages.' },
  ];
  nom = this.data?.nom ?? '';
  email = this.data?.email ?? '';
  role = this.data?.roles.includes('ROLE_ADMIN') ? 'ROLE_ADMIN' : 'ROLE_AGENT';
  motDePasse = '';

  async enregistrer(): Promise<void> {
    const corps: Record<string, unknown> = { nom: this.nom, email: this.email, roles: [this.role] };
    if (this.motDePasse) {
      corps['plainPassword'] = this.motDePasse;
    }
    try {
      if (this.data) {
        await this.api.modifier('utilisateurs', this.data.id, corps);
      } else {
        await this.api.creer('utilisateurs', corps);
      }
      this.ref.fermer(true);
    } catch (e) {
      this.erreur.set(messageErreur(e));
    }
  }
}

@Component({
  selector: 'lr-utilisateurs',
  standalone: true,
  template: `
    <div class="page-header d-print-none">
      <div class="container-xl">
        <div class="row g-2 align-items-center">
          <div class="col">
            <div class="page-pretitle">Administration</div>
            <h2 class="page-title">Utilisateurs</h2>
          </div>
          <div class="col-auto ms-auto">
            <button class="btn btn-primary" (click)="ouvrir(null)"><i class="ti ti-user-plus icon"></i>Nouvel utilisateur</button>
          </div>
        </div>
      </div>
    </div>

    <div class="page-body">
      <div class="container-xl">
        <div class="card">
          <div class="table-responsive">
            <table class="table table-vcenter card-table">
              <thead><tr><th>Nom</th><th>E-mail</th><th>Rôle</th><th></th></tr></thead>
              <tbody>
                @for (u of utilisateurs(); track u.id) {
                  <tr>
                    <td>
                      <div class="d-flex align-items-center">
                        <span class="avatar avatar-sm me-2" [class.bg-orange-lt]="estAdmin(u)" [class.bg-primary-lt]="!estAdmin(u)">{{ initiales(u.nom) }}</span>
                        <span class="fw-medium">{{ u.nom }}</span>
                        @if (u.id === auth.profil()?.id) { <span class="badge bg-secondary-lt ms-2">vous</span> }
                      </div>
                    </td>
                    <td class="text-secondary">{{ u.email }}</td>
                    <td>
                      @if (estAdmin(u)) { <span class="badge bg-orange-lt">Administrateur</span> } @else { <span class="badge bg-primary-lt">Agent</span> }
                    </td>
                    <td class="actions">
                      <div class="btn-list flex-nowrap justify-content-end">
                        <button class="btn btn-icon btn-ghost-secondary" (click)="ouvrir(u)" title="Modifier" aria-label="Modifier"><i class="ti ti-edit icon"></i></button>
                        <button class="btn btn-icon btn-ghost-danger" (click)="supprimer(u)" [disabled]="u.id === auth.profil()?.id" title="Supprimer" aria-label="Supprimer"><i class="ti ti-trash icon"></i></button>
                      </div>
                    </td>
                  </tr>
                }
              </tbody>
            </table>
          </div>
        </div>
      </div>
    </div>
  `,
})
export class UtilisateursComponent implements OnInit {
  private readonly api = inject(ApiService);
  private readonly dialogue = inject(Dialogue);
  private readonly toasts = inject(Toasts);
  readonly auth = inject(AuthService);
  readonly utilisateurs = signal<Utilisateur[]>([]);

  ngOnInit(): void {
    this.charger();
  }

  estAdmin(u: Utilisateur): boolean {
    return u.roles.includes('ROLE_ADMIN');
  }

  initiales(nom: string): string {
    return nom.split(/\s+/).map((m) => m[0] ?? '').join('').slice(0, 2).toUpperCase();
  }

  async charger(): Promise<void> {
    try {
      this.utilisateurs.set(await this.api.tout<Utilisateur>('utilisateurs'));
    } catch (e) {
      this.toasts.erreur(e);
    }
  }

  async ouvrir(u: Utilisateur | null): Promise<void> {
    if (await this.dialogue.ouvrir<boolean>(UtilisateurDialogComponent, u)) {
      this.toasts.succes(u ? 'Utilisateur modifié.' : 'Utilisateur créé.');
      this.charger();
    }
  }

  async supprimer(u: Utilisateur): Promise<void> {
    if (!(await this.dialogue.confirmer(`Supprimer le compte de ${u.nom} ?`, 'Cette personne ne pourra plus se connecter au backoffice ni à l\'appli.'))) {
      return;
    }
    try {
      await this.api.supprimer('utilisateurs', u.id);
      this.toasts.succes(`Compte de ${u.nom} supprimé.`);
      this.charger();
    } catch (e) {
      this.toasts.erreur(e);
    }
  }
}
