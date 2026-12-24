import { Component, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { ApiService } from '../core/api.service';
import { AuthService } from '../core/auth.service';
import { messageErreur } from '../core/auth.interceptor';
import { DialogueRef, EnteteDialogueComponent } from '../ui/dialogue';
import { ErreurFormulaireComponent } from '../ui/erreur-formulaire.component';

/** « Mon compte » : la personne connectée change son nom et/ou son mot de passe (tout rôle). */
@Component({
  selector: 'lr-compte-dialog',
  standalone: true,
  imports: [ErreurFormulaireComponent, FormsModule, EnteteDialogueComponent],
  template: `
    <lr-entete-dialogue titre="Mon compte" />
    <div class="modal-body">
      <div class="d-flex align-items-center mb-4">
        <span class="avatar avatar-md me-3" [class.bg-orange-lt]="auth.estAdmin()" [class.bg-primary-lt]="!auth.estAdmin()">{{ initiales() }}</span>
        <div>
          <div class="fw-medium">{{ auth.profil()?.email }}</div>
          <div class="text-secondary small">{{ auth.estAdmin() ? 'Administrateur' : 'Agent' }} · l'e-mail et le rôle se changent par un administrateur</div>
        </div>
      </div>
      <div class="mb-3">
        <label class="form-label required" for="c-nom">Nom affiché</label>
        <input id="c-nom" class="form-control" [(ngModel)]="nom" maxlength="120" />
      </div>

      <div class="hr-text">Mot de passe</div>
      <div class="mb-3">
        <label class="form-label" for="c-actuel">Mot de passe actuel</label>
        <input id="c-actuel" type="password" class="form-control" [(ngModel)]="actuel" autocomplete="current-password" />
      </div>
      <div class="row g-2">
        <div class="col-sm-6">
          <label class="form-label" for="c-nouveau">Nouveau</label>
          <input id="c-nouveau" type="password" class="form-control" [(ngModel)]="nouveau" autocomplete="new-password"
                 [class.is-invalid]="nouveau.length > 0 && nouveau.length < 8" />
          <div class="invalid-feedback">8 caractères minimum.</div>
        </div>
        <div class="col-sm-6">
          <label class="form-label" for="c-confirmation">Confirmation</label>
          <input id="c-confirmation" type="password" class="form-control" [(ngModel)]="confirmation" autocomplete="new-password"
                 [class.is-invalid]="confirmation.length > 0 && confirmation !== nouveau" />
          <div class="invalid-feedback">Les deux saisies diffèrent.</div>
        </div>
      </div>
      <div class="form-hint mt-2">Laissez ces champs vides pour garder le mot de passe actuel.</div>
    </div>
    <lr-erreur-formulaire [message]="erreur()" (fermer)="erreur.set(null)" />
    <div class="modal-footer">
      <button type="button" class="btn me-auto" (click)="ref.fermer()">Annuler</button>
      <button type="button" class="btn btn-primary" (click)="enregistrer()" [disabled]="!valide() || enCours()">
        @if (enCours()) { <span class="spinner-border spinner-border-sm me-2"></span> }
        Enregistrer
      </button>
    </div>
  `,
})
export class CompteDialogComponent {
  readonly ref = inject(DialogueRef<boolean>);
  readonly auth = inject(AuthService);
  private readonly api = inject(ApiService);
  readonly erreur = signal<string | null>(null);
  readonly enCours = signal(false);

  nom = this.auth.profil()?.nom ?? '';
  actuel = '';
  nouveau = '';
  confirmation = '';

  initiales(): string {
    return this.nom.split(/\s+/).map((m) => m[0] ?? '').join('').slice(0, 2).toUpperCase() || '?';
  }

  valide(): boolean {
    if (!this.nom.trim()) {
      return false;
    }
    if (!this.nouveau) {
      return true;
    }
    return this.nouveau.length >= 8 && this.nouveau === this.confirmation && this.actuel.length > 0;
  }

  async enregistrer(): Promise<void> {
    this.erreur.set(null);
    this.enCours.set(true);
    try {
      const corps: { nom: string; motDePasseActuel?: string; nouveauMotDePasse?: string } = { nom: this.nom.trim() };
      if (this.nouveau) {
        corps.motDePasseActuel = this.actuel;
        corps.nouveauMotDePasse = this.nouveau;
      }
      this.auth.mettreAJourProfil(await this.api.modifierMonCompte(corps));
      this.ref.fermer(true);
    } catch (e) {
      this.erreur.set(messageErreur(e));
    } finally {
      this.enCours.set(false);
    }
  }
}
