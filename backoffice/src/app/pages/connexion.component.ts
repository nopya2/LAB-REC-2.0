import { Component, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { Router } from '@angular/router';
import { AuthService } from '../core/auth.service';
import { messageErreur } from '../core/auth.interceptor';

@Component({
  selector: 'lr-connexion',
  standalone: true,
  imports: [FormsModule],
  template: `
    <div class="page page-center">
      <div class="container container-tight py-4">
        <div class="text-center mb-4">
          <span class="d-inline-flex align-items-center gap-2 fs-2 fw-bold">
            <svg viewBox="0 0 108 108" width="44" height="44" aria-hidden="true"><circle cx="54" cy="54" r="50" fill="#0B1F33"/><path fill="#E8731A" d="M28 46h6v16h-6zM40 36h6v36h-6zM52 26h6v56h-6zM64 38h6v32h-6zM76 48h6v12h-6z"/></svg>
            LAB REC
          </span>
        </div>
        <div class="card card-md">
          <div class="card-body">
            <h2 class="h2 text-center mb-1">Connexion au backoffice</h2>
            <p class="text-center text-secondary mb-4">Comptage des diffusions musicales — Gabon</p>
            <form (ngSubmit)="connecter()" autocomplete="on" novalidate>
              <div class="mb-3">
                <label class="form-label" for="email">Adresse e-mail</label>
                <input id="email" type="email" class="form-control" name="email" [(ngModel)]="email" required autocomplete="username" placeholder="vous@exemple.ga" />
              </div>
              <div class="mb-2">
                <label class="form-label" for="mdp">Mot de passe</label>
                <div class="input-group input-group-flat">
                  <input id="mdp" [type]="voir() ? 'text' : 'password'" class="form-control" name="mdp" [(ngModel)]="motDePasse" required autocomplete="current-password" />
                  <span class="input-group-text">
                    <a href="#" class="link-secondary" [title]="voir() ? 'Masquer' : 'Afficher'" (click)="$event.preventDefault(); voir.set(!voir())">
                      <i class="ti icon" [class.ti-eye]="!voir()" [class.ti-eye-off]="voir()"></i>
                    </a>
                  </span>
                </div>
              </div>
              @if (erreur()) {
                <div class="alert alert-danger mt-3 mb-0" role="alert">{{ erreur() }}</div>
              }
              <div class="form-footer">
                <button type="submit" class="btn btn-primary w-100" [disabled]="enCours() || !email || !motDePasse">
                  @if (enCours()) { <span class="spinner-border spinner-border-sm me-2" role="status"></span> }
                  Se connecter
                </button>
              </div>
            </form>
          </div>
        </div>
        <div class="text-center text-secondary mt-3">
          <a href="/aide/" class="link-secondary"><i class="ti ti-device-mobile-down me-1"></i>Application Android et guide utilisateur</a>
        </div>
      </div>
    </div>
  `,
})
export class ConnexionComponent {
  private readonly auth = inject(AuthService);
  private readonly router = inject(Router);
  email = '';
  motDePasse = '';
  readonly voir = signal(false);
  readonly enCours = signal(false);
  readonly erreur = signal<string | null>(null);

  async connecter(): Promise<void> {
    this.enCours.set(true);
    this.erreur.set(null);
    try {
      await this.auth.connecter(this.email.trim(), this.motDePasse);
      await this.router.navigate(['/tableau-de-bord']);
    } catch (e) {
      const m = messageErreur(e);
      this.erreur.set(/credentials/i.test(m) ? 'E-mail ou mot de passe incorrect.' : m);
    } finally {
      this.enCours.set(false);
    }
  }
}
