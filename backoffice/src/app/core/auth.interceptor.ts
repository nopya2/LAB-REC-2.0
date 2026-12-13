import { HttpErrorResponse, HttpInterceptorFn } from '@angular/common/http';
import { inject } from '@angular/core';
import { catchError, throwError } from 'rxjs';
import { AuthService } from './auth.service';

/** Ajoute le jeton JWT ; une réponse 401 (jeton expiré) renvoie à la connexion. */
export const authInterceptor: HttpInterceptorFn = (req, next) => {
  const auth = inject(AuthService);
  const jeton = auth.jeton;
  const estLogin = req.url.endsWith('/api/login');
  const requete = jeton && !estLogin ? req.clone({ setHeaders: { Authorization: `Bearer ${jeton}` } }) : req;
  return next(requete).pipe(
    catchError((e: HttpErrorResponse) => {
      if (e.status === 401 && !estLogin) {
        auth.deconnecter();
      }
      return throwError(() => e);
    }),
  );
};

/** Message lisible depuis une erreur API Platform / Symfony / Lexik. */
export function messageErreur(e: unknown): string {
  if (e instanceof HttpErrorResponse) {
    const b = e.error;
    if (b && typeof b === 'object') {
      if (Array.isArray(b.violations) && b.violations.length) {
        return b.violations.map((v: { propertyPath: string; message: string }) => (v.propertyPath ? `${v.propertyPath} : ` : '') + v.message).join(' · ');
      }
      return b.detail ?? b['hydra:description'] ?? b.description ?? b.message ?? b.title ?? `Erreur ${e.status}`;
    }
    if (e.status === 0) {
      return 'Serveur injoignable.';
    }
    return `Erreur ${e.status}`;
  }
  return String(e);
}
