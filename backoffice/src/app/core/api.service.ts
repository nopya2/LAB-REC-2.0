import { HttpClient, HttpEvent, HttpHeaders, HttpParams } from '@angular/common/http';
import { Injectable, inject } from '@angular/core';
import { Observable, firstValueFrom, map } from 'rxjs';
import { CouvertureLieu, DonneesCarte, Enrolement, RedevanceLieu, Repertoire, RevenusOeuvre, StatHeure, Filtre, Notification, Page, Reglage, Resume, StatLieu, StatOeuvre, StatPeriode } from './models';
import { Profil } from './auth.service';

type Params = Record<string, string | number | boolean | null | undefined>;

const LD = new HttpHeaders({ Accept: 'application/ld+json' });
const PATCH = new HttpHeaders({ Accept: 'application/ld+json', 'Content-Type': 'application/merge-patch+json' });

/** Accès à l'API LAB REC (API Platform en JSON-LD + contrôleurs de statistiques). */
@Injectable({ providedIn: 'root' })
export class ApiService {
  private readonly http = inject(HttpClient);

  liste<T>(ressource: string, params: Params = {}): Promise<Page<T>> {
    return firstValueFrom(
      this.http.get<Record<string, unknown>>(`/api/${ressource}`, { headers: LD, params: nettoyer(params) }).pipe(
        map((r) => ({
          items: (r['member'] ?? r['hydra:member'] ?? []) as T[],
          total: (r['totalItems'] ?? r['hydra:totalItems'] ?? 0) as number,
        })),
      ),
    );
  }

  tout<T>(ressource: string, params: Params = {}): Promise<T[]> {
    return this.liste<T>(ressource, { itemsPerPage: 500, ...params }).then((p) => p.items);
  }

  creer<T>(ressource: string, corps: unknown): Promise<T> {
    return firstValueFrom(this.http.post<T>(`/api/${ressource}`, corps, { headers: LD }));
  }

  modifier<T>(ressource: string, id: number, corps: unknown): Promise<T> {
    return firstValueFrom(this.http.patch<T>(`/api/${ressource}/${id}`, corps, { headers: PATCH }));
  }

  supprimer(ressource: string, id: number): Promise<unknown> {
    return firstValueFrom(this.http.delete(`/api/${ressource}/${id}`));
  }

  /** Dépôt du MP3 d'une oeuvre, avec progression. */
  deposerAudio(oeuvreId: number, fichier: File): Observable<HttpEvent<unknown>> {
    const fd = new FormData();
    fd.append('fichier', fichier, fichier.name);
    return this.http.post(`/api/oeuvres/${oeuvreId}/audio`, fd, { reportProgress: true, observe: 'events' });
  }

  reindexer(oeuvreId: number): Promise<unknown> {
    return firstValueFrom(this.http.post(`/api/oeuvres/${oeuvreId}/reindexer`, {}));
  }

  resume(f: Filtre): Promise<Resume> {
    return firstValueFrom(this.http.get<Resume>('/api/stats/resume', { params: nettoyer({ ...f }) }));
  }

  statsOeuvres(f: Filtre, limite = 10): Promise<StatOeuvre[]> {
    return firstValueFrom(this.http.get<StatOeuvre[]>('/api/stats/oeuvres', { params: nettoyer({ ...f, limite }) }));
  }

  statsLieux(f: Filtre): Promise<StatLieu[]> {
    return firstValueFrom(this.http.get<StatLieu[]>('/api/stats/lieux', { params: nettoyer({ ...f }) }));
  }

  /** Carte du tableau de bord : tous les lieux actifs, le filtre « lieu » est ignoré côté serveur. */
  carte(f: Filtre): Promise<DonneesCarte> {
    return firstValueFrom(this.http.get<DonneesCarte>('/api/stats/carte', { params: nettoyer({ ...f, lieu: null }) }));
  }

  /** Heures de pointe : jour de la semaine × heure locale. */
  heures(f: Filtre): Promise<StatHeure[]> {
    return firstValueFrom(this.http.get<StatHeure[]>('/api/stats/heures', { params: nettoyer({ ...f }) }));
  }

  /** Répertoire diffusé : national / étranger, genres, langues. */
  repertoire(f: Filtre): Promise<Repertoire> {
    return firstValueFrom(this.http.get<Repertoire>('/api/stats/repertoire', { params: nettoyer({ ...f }) }));
  }

  redevanceLieu(id: number): Promise<RedevanceLieu> {
    return firstValueFrom(this.http.get<RedevanceLieu>(`/api/lieux/${id}/redevance`));
  }

  revenusOeuvre(id: number): Promise<RevenusOeuvre> {
    return firstValueFrom(this.http.get<RevenusOeuvre>(`/api/oeuvres/${id}/revenus`));
  }

  statsPeriode(f: Filtre, granularite: string): Promise<StatPeriode[]> {
    return firstValueFrom(this.http.get<StatPeriode[]>('/api/stats/periode', { params: nettoyer({ ...f, granularite }) }));
  }

  reglages(): Promise<{ reglages: Reglage[]; algoVersion: number }> {
    return firstValueFrom(this.http.get<{ reglages: Reglage[]; algoVersion: number }>('/api/reglages'));
  }

  enregistrerReglages(valeurs: Record<string, number>): Promise<{ reglages: Reglage[] }> {
    return firstValueFrom(this.http.put<{ reglages: Reglage[] }>('/api/reglages', valeurs));
  }

  /** Modifie son propre compte (nom, mot de passe) : ouvert à tous les rôles. */
  modifierMonCompte(corps: { nom?: string; motDePasseActuel?: string; nouveauMotDePasse?: string }): Promise<Profil> {
    return firstValueFrom(this.http.patch<Profil>('/api/me', corps));
  }

  enrolements(): Promise<{ enrolements: Enrolement[] }> {
    return firstValueFrom(this.http.get<{ enrolements: Enrolement[] }>('/api/enrolements'));
  }

  creerEnrolement(corps: { nom?: string | null; lieu?: number | null; dureeHeures: number }): Promise<Enrolement> {
    return firstValueFrom(this.http.post<Enrolement>('/api/enrolements', corps));
  }

  supprimerEnrolement(id: number): Promise<unknown> {
    return firstValueFrom(this.http.delete(`/api/enrolements/${id}`));
  }

  revoquerAppareil(id: number): Promise<unknown> {
    return firstValueFrom(this.http.post(`/api/appareils/${id}/revoquer`, {}));
  }

  couverture(du: string, au: string, lieu?: number | null): Promise<{ du: string; au: string; lieux: CouvertureLieu[] }> {
    return firstValueFrom(this.http.get<{ du: string; au: string; lieux: CouvertureLieu[] }>('/api/stats/couverture', { params: nettoyer({ du, au, lieu }) }));
  }

  /** Ouvre l'abonnement Mercure : le serveur pose le cookie d'autorisation du hub et renvoie l'adresse et les sujets. */
  abonnementTempsReel(): Promise<{ actif: boolean; hub?: string; sujets?: string[]; expire?: string }> {
    return firstValueFrom(this.http.post<{ actif: boolean; hub?: string; sujets?: string[]; expire?: string }>('/api/temps-reel/abonnement', {}));
  }

  notifications(): Promise<{ notifications: Notification[] }> {
    return firstValueFrom(this.http.get<{ notifications: Notification[] }>('/api/notifications'));
  }

  // ── Routes « métier » (JSON simple) : chemin relatif à /api/

  get<T>(chemin: string, params: Params = {}): Promise<T> {
    return firstValueFrom(this.http.get<T>(`/api/${chemin}`, { params: nettoyer(params) }));
  }

  post<T>(chemin: string, corps: unknown = {}): Promise<T> {
    return firstValueFrom(this.http.post<T>(`/api/${chemin}`, corps));
  }

  put<T>(chemin: string, corps: unknown): Promise<T> {
    return firstValueFrom(this.http.put<T>(`/api/${chemin}`, corps));
  }

  /** Ouvre un PDF authentifié dans un nouvel onglet. */
  async ouvrirPdf(chemin: string): Promise<void> {
    const onglet = window.open('', '_blank');
    const blob = await firstValueFrom(this.http.get(chemin, { responseType: 'blob' }));
    const url = URL.createObjectURL(blob);
    if (onglet) {
      onglet.location.href = url;
    } else {
      window.location.href = url;
    }
    setTimeout(() => URL.revokeObjectURL(url), 60_000);
  }

  /** Téléchargement authentifié (CSV, PDF) : le jeton ne passe pas par un simple lien. */
  async telecharger(chemin: string, f: Filtre | Params, nomParDefaut: string): Promise<void> {
    const r = await firstValueFrom(this.http.get(chemin, { params: nettoyer({ ...f }), responseType: 'blob', observe: 'response' }));
    const dispo = r.headers.get('Content-Disposition') ?? '';
    const nom = /filename="?([^";]+)"?/.exec(dispo)?.[1] ?? nomParDefaut;
    const url = URL.createObjectURL(r.body!);
    const a = document.createElement('a');
    a.href = url;
    a.download = nom;
    a.click();
    setTimeout(() => URL.revokeObjectURL(url), 10_000);
  }
}

function nettoyer(p: Params): HttpParams {
  let hp = new HttpParams();
  for (const [k, v] of Object.entries(p)) {
    if (v !== null && v !== undefined && v !== '') {
      hp = hp.set(k, String(v));
    }
  }
  return hp;
}

export const iri = (ressource: string, id: number | null | undefined): string | null => (id ? `/api/${ressource}/${id}` : null);
