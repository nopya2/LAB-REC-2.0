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

/** Libellés affichés pour les champs cités par les erreurs de validation de l'API (propertyPath). */
const LIBELLES_CHAMPS: Record<string, string> = {
  adresse: 'Adresse', artiste: 'Artiste', categorie: 'Catégorie', code: 'Code', codeIpi: 'Code IPI', description: 'Description',
  email: 'E-mail', horaires: 'Horaires', identifiant: 'Identifiant', isrc: 'ISRC', latitude: 'Latitude', libelle: 'Libellé',
  longitude: 'Longitude', nature: 'Nature', nbPlaces: 'Nombre de places', nom: 'Nom', ordre: "Ordre d'affichage", origine: 'Origine',
  plainPassword: 'Mot de passe', quartier: 'Quartier', roles: 'Rôle', surfaceM2: 'Surface', telephone: 'Téléphone', titre: 'Titre',
  ville: 'Ville', genre: 'Genre', langue: 'Langue',
};
/** Champs techniques dont le message se suffit à lui-même (ex. unicité du couple type + code). */
const CHAMPS_SANS_PREFIXE = new Set(['type']);

function prefixeChamp(chemin: string | undefined, message: string): string {
  if (!chemin || CHAMPS_SANS_PREFIXE.has(chemin)) {
    return '';
  }
  const libelle = LIBELLES_CHAMPS[chemin] ?? chemin;
  // Le message nomme déjà le champ (« Adresse : 255 caractères au plus. ») : pas de doublon.
  return message.toLowerCase().startsWith(libelle.toLowerCase()) ? '' : `${libelle} : `;
}

/** Message lisible depuis une erreur API Platform / Symfony / Lexik. */
export function messageErreur(e: unknown): string {
  if (e instanceof HttpErrorResponse) {
    const b = e.error;
    if (b && typeof b === 'object') {
      if (Array.isArray(b.violations) && b.violations.length) {
        return b.violations.map((v: { propertyPath: string; message: string }) => prefixeChamp(v.propertyPath, v.message) + v.message).join(' · ');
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
