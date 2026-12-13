import { Injectable, computed, inject, signal } from '@angular/core';
import { ApiService } from './api.service';
import { Referentiel, TypeReferentiel } from './models';

/**
 * Listes gérées (catégories de lieu, genres, langues), chargées une fois et partagées par les pages :
 * options des formulaires et libellés à afficher à la place des codes.
 */
@Injectable({ providedIn: 'root' })
export class Referentiels {
  private readonly api = inject(ApiService);
  private readonly valeurs = signal<Referentiel[]>([]);
  private chargement: Promise<void> | null = null;

  readonly toutes = computed(() => this.valeurs());

  /** Charge (ou recharge avec force) toutes les listes. */
  charger(force = false): Promise<void> {
    if (!this.chargement || force) {
      this.chargement = this.api.tout<Referentiel>('referentiels').then(
        (r) => this.valeurs.set(r),
        () => { this.chargement = null; },
      );
    }
    return this.chargement;
  }

  /** Valeurs proposées dans un formulaire : actives, plus la valeur actuelle si elle a été désactivée depuis. */
  options(type: TypeReferentiel, actuelle?: string | null): Referentiel[] {
    return this.valeurs().filter((r) => r.type === type && (r.actif || r.code === actuelle));
  }

  libelle(type: TypeReferentiel, code: string | null | undefined): string {
    if (!code) return '';
    return this.valeurs().find((r) => r.type === type && r.code === code)?.libelle ?? code;
  }
}
