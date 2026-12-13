import { HttpClient } from '@angular/common/http';
import { Injectable, computed, inject, signal } from '@angular/core';
import { Router } from '@angular/router';
import { firstValueFrom } from 'rxjs';

export interface Profil {
  id: number;
  email: string;
  nom: string;
  roles: string[];
}

const CLE_JETON = 'labrec.jeton';
const CLE_PROFIL = 'labrec.profil';

/** Session JWT (LexikJWT) : jeton et profil gardés dans le localStorage. */
@Injectable({ providedIn: 'root' })
export class AuthService {
  private readonly http = inject(HttpClient);
  private readonly router = inject(Router);

  private readonly _jeton = signal<string | null>(localStorage.getItem(CLE_JETON));
  private readonly _profil = signal<Profil | null>(JSON.parse(localStorage.getItem(CLE_PROFIL) ?? 'null'));

  readonly profil = this._profil.asReadonly();
  readonly connecte = computed(() => this._jeton() !== null && !this.expire(this._jeton()!));
  readonly estAdmin = computed(() => this._profil()?.roles.includes('ROLE_ADMIN') ?? false);

  get jeton(): string | null {
    return this._jeton();
  }

  async connecter(email: string, motDePasse: string): Promise<void> {
    const r = await firstValueFrom(this.http.post<{ token: string; user: Profil }>('/api/login', { email, password: motDePasse }));
    localStorage.setItem(CLE_JETON, r.token);
    localStorage.setItem(CLE_PROFIL, JSON.stringify(r.user));
    this._jeton.set(r.token);
    this._profil.set(r.user);
  }

  /** Met à jour le profil gardé en session (après modification de son compte). */
  mettreAJourProfil(p: Profil): void {
    localStorage.setItem(CLE_PROFIL, JSON.stringify(p));
    this._profil.set(p);
  }

  deconnecter(redirection = true): void {
    localStorage.removeItem(CLE_JETON);
    localStorage.removeItem(CLE_PROFIL);
    this._jeton.set(null);
    this._profil.set(null);
    if (redirection) {
      this.router.navigate(['/connexion']);
    }
  }

  private expire(jeton: string): boolean {
    try {
      const payload = JSON.parse(atob(jeton.split('.')[1].replace(/-/g, '+').replace(/_/g, '/')));
      return typeof payload.exp === 'number' && payload.exp * 1000 < Date.now();
    } catch {
      return true;
    }
  }
}
