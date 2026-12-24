import { Injectable, Signal, computed, inject, signal } from '@angular/core';
import { ApiService } from './api.service';
import { Referentiel, TypeReferentiel } from './models';
import type { Option, SourceOptions } from '../ui/choix-recherche.component';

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

  private readonly choixParType = new Map<TypeReferentiel, Signal<Option[]>>();
  private readonly sourceParType = new Map<string, SourceOptions>();

  /**
   * Toutes les valeurs d'une liste en options de lr-choix-recherche (référence stable, à jour après rechargement).
   * Les valeurs désactivées y figurent, marquées, pour afficher une valeur ancienne et filtrer dessus.
   */
  choix(type: TypeReferentiel, cle: 'code' | 'libelle' = 'code'): Signal<Option[]> {
    const k = (cle === 'code' ? type : `${type}:libelle`) as TypeReferentiel;
    let s = this.choixParType.get(k);
    if (!s) {
      s = computed(() => this.valeurs().filter((r) => r.type === type).map((r) => ({ id: r[cle], libelle: r.actif ? r.libelle : `${r.libelle} (désactivé)` })));
      this.choixParType.set(k, s);
    }
    return s;
  }

  /**
   * Recherche d'une liste sur le serveur (?q= : libellé ou code, sans accents ni majuscules).
   * actives : seulement les valeurs actives (formulaires) ; sinon toutes (filtres).
   */
  source(type: TypeReferentiel, actives = true, cle: 'code' | 'libelle' = 'code'): SourceOptions {
    const k = `${type}:${actives}:${cle}`;
    let f = this.sourceParType.get(k);
    if (!f) {
      f = (q) =>
        this.api.tout<Referentiel>('referentiels', { type, q, actif: actives ? true : null }).then((r) =>
          r.map((v) => ({ id: v[cle], libelle: v.actif ? v.libelle : `${v.libelle} (désactivé)`, detail: v.description ?? null })),
        );
      this.sourceParType.set(k, f);
    }
    return f;
  }

  libelle(type: TypeReferentiel, code: string | null | undefined): string {
    if (!code) return '';
    return this.valeurs().find((r) => r.type === type && r.code === code)?.libelle ?? code;
  }
}
