import { Component, ElementRef, HostListener, Injector, OnDestroy, afterNextRender, computed, forwardRef, inject, input, signal, viewChild } from '@angular/core';
import { ControlValueAccessor, NG_VALUE_ACCESSOR } from '@angular/forms';
import { ApiService } from '../core/api.service';
import { AyantDroit, Lieu, Oeuvre, TYPES_LIEU } from '../core/models';

/** Identifiant d'une option : id numérique (lieu, œuvre…) ou texte (code, IRI, nom de ville). */
export type IdOption = number | string;

export interface Option {
  id: IdOption;
  libelle: string;
  /** Texte secondaire (type, ville, artiste…), affiché en gris et pris en compte dans la recherche. */
  detail?: string | null;
}

/** Recherche côté serveur : reçoit le texte tapé (vide à l'ouverture), renvoie les options trouvées. */
export type SourceOptions = (terme: string) => Promise<Option[]>;

/** Paires [valeur, libellé] (constantes du modèle) → options. */
export const optionsDe = (paires: Record<string, string> | readonly (readonly [IdOption, string])[]): Option[] =>
  (Array.isArray(paires) ? paires : Object.entries(paires)).map(([id, libelle]) => ({ id, libelle }));

/** Lieux → options (« Bar · Libreville » en détail, cherchable). */
export const optionsLieux = (lieux: Lieu[]): Option[] =>
  lieux.map((l) => ({ id: l.id, libelle: l.nom, detail: [TYPES_LIEU[l.type] ?? l.type, l.ville].filter(Boolean).join(' · ') }));

/** Ayants droit → options (nature et code IPI en détail, cherchables). */
export const optionsAyants = (ayants: AyantDroit[]): Option[] =>
  ayants.map((a) => ({ id: a.id, libelle: a.nom, detail: [a.nature === 'societe' ? 'Société' : 'Personne', a.codeIpi ? 'IPI ' + a.codeIpi : null].filter(Boolean).join(' · ') }));

/** Œuvres → options (artiste et ISRC en détail, cherchables). */
export const optionsOeuvres = (oeuvres: Oeuvre[]): Option[] =>
  oeuvres.map((o) => ({ id: o.id, libelle: o.titre, detail: [o.artiste, o.isrc].filter(Boolean).join(' · ') }));

/** Recherche des lieux sur le serveur (?q= : nom, ville, quartier, exploitant). */
export const sourceLieux = (api: ApiService): SourceOptions => (q) =>
  api.liste<Lieu>('lieux', { q, itemsPerPage: 50, 'order[nom]': 'asc' }).then((p) => optionsLieux(p.items));

/** Recherche des œuvres sur le serveur (?q= : titre, artiste, ISRC). */
export const sourceOeuvres = (api: ApiService): SourceOptions => (q) =>
  api.liste<Oeuvre>('oeuvres', { q, itemsPerPage: 50, 'order[titre]': 'asc' }).then((p) => optionsOeuvres(p.items));

/** Recherche des ayants droit sur le serveur (?q= : nom, code IPI). */
export const sourceAyants = (api: ApiService, actifs = true): SourceOptions => (q) =>
  api.liste<AyantDroit>('ayants_droit', { q, itemsPerPage: 50, 'order[nom]': 'asc', actif: actifs ? true : null }).then((p) => optionsAyants(p.items));

let compteur = 0;

/** Sans accents ni majuscules, pour une recherche tolérante (« liberte » trouve « Liberté »). */
const plier = (s: string) => s.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase();

/**
 * Liste déroulante du backoffice, à la place d'un <select> natif (même style partout, menu non coupé par les
 * fenêtres modales). Avec [(ngModel)] ou formControlName ; la valeur est l'id de l'option, ou null pour « aucun ».
 * - Champ de recherche affiché pour les listes longues (plus de 8 options) ou si [recherchable]="true".
 * - [source] : recherche faite par le serveur (le texte tapé est envoyé, avec un court délai) ; [options] sert alors
 *   à afficher le libellé de la valeur actuelle et de premier choix en attendant la réponse.
 */
@Component({
  selector: 'lr-choix-recherche',
  standalone: true,
  providers: [{ provide: NG_VALUE_ACCESSOR, useExisting: forwardRef(() => ChoixRechercheComponent), multi: true }],
  template: `
    <div class="lr-choix" [class.ouvert]="ouvert()">
      <button
        #bouton
        type="button"
        class="form-select text-start text-truncate"
        [class.form-select-sm]="taille() === 'sm'"
        [id]="inputId()"
        [disabled]="desactive()"
        [attr.aria-label]="ariaLabel()"
        aria-haspopup="listbox"
        [attr.aria-expanded]="ouvert()"
        [attr.aria-controls]="ouvert() ? idListe : null"
        [attr.aria-activedescendant]="ouvert() && !avecRecherche() && actif() >= 0 ? idListe + '-' + actif() : null"
        (click)="basculer()"
        (keydown)="toucheBouton($event)"
      >
        @if (choisie(); as o) { {{ o.libelle }} } @else { <span class="text-secondary-emphasis">{{ tous() }}</span> }
      </button>
      @if (ouvert()) {
        <div class="dropdown-menu show lr-choix-menu" [class.pt-1]="!avecRecherche()" [style.top.px]="pos().top" [style.bottom.px]="pos().bottom" [style.left.px]="pos().left" [style.width.px]="pos().width">
          @if (avecRecherche()) {
            <div class="px-2 pb-2">
              <div class="input-icon">
                <span class="input-icon-addon">
                  @if (chargement()) { <span class="spinner-border spinner-border-sm" role="status" aria-label="Recherche en cours"></span> } @else { <i class="ti ti-search"></i> }
                </span>
                <input
                  #champ
                  type="search"
                  class="form-control"
                  role="combobox"
                  aria-autocomplete="list"
                  [attr.aria-controls]="idListe"
                  [attr.aria-activedescendant]="actif() >= 0 ? idListe + '-' + actif() : null"
                  [placeholder]="placeholder()"
                  [value]="recherche()"
                  (input)="saisir($event)"
                  (keydown)="naviguer($event)"
                  autocomplete="off"
                />
              </div>
            </div>
          }
          <div class="lr-choix-liste" role="listbox" [id]="idListe">
            @if (vide()) {
              <button type="button" role="option" tabindex="-1" class="dropdown-item" [class.active]="actif() === -1" [attr.aria-selected]="valeur() === null" (click)="choisir(null)" (mouseenter)="actif.set(-1)">
                @if (valeur() === null) { <i class="ti ti-check me-1"></i> }{{ tous() }}
              </button>
            }
            @for (o of filtrees(); track o.id; let i = $index) {
              <button
                type="button"
                role="option"
                tabindex="-1"
                class="dropdown-item d-block"
                [id]="idListe + '-' + i"
                [class.active]="actif() === i"
                [attr.aria-selected]="o.id === valeur()"
                (click)="choisir(o.id)"
                (mouseenter)="actif.set(i)"
              >
                <div class="text-truncate">@if (o.id === valeur()) { <i class="ti ti-check me-1"></i> }{{ o.libelle }}</div>
                @if (o.detail) { <div class="small text-secondary text-truncate">{{ o.detail }}</div> }
              </button>
            } @empty {
              <div class="dropdown-item-text text-secondary small">
                @if (chargement()) { Recherche… } @else if (erreur()) { Recherche impossible, réessayez. } @else { Aucun résultat pour « {{ recherche() }} » }
              </div>
            }
          </div>
          @if (reste() > 0) {
            <div class="dropdown-item-text text-secondary small border-top">{{ reste() }} autre(s) : précisez la recherche</div>
          }
        </div>
      }
    </div>
  `,
  styles: `
    :host { display: block; }
    .lr-choix { position: relative; }
    /* Position fixe : le menu n'est pas coupé par un conteneur défilant (tableau, fenêtre modale). */
    .lr-choix-menu { position: fixed; min-width: 12rem; max-width: 28rem; padding-top: .5rem; z-index: 1080; margin: 0; }
    .lr-choix-liste { max-height: 18rem; overflow-y: auto; }
    .lr-choix-liste .dropdown-item.active .text-secondary { color: inherit !important; opacity: .8; }
  `,
})
export class ChoixRechercheComponent implements ControlValueAccessor, OnDestroy {
  readonly options = input<Option[]>([]);
  /** Libellé de l'entrée « pas de filtre » (ou du bouton tant que rien n'est choisi quand vide = false). */
  readonly tous = input('Tous');
  /** false : valeur obligatoire, pas d'entrée « aucun » dans la liste. */
  readonly vide = input(true);
  readonly placeholder = input('Rechercher…');
  readonly ariaLabel = input<string | null>(null);
  /** id posé sur le bouton, pour un <label for>. */
  readonly inputId = input<string | null>(null);
  /** Champ de recherche : null = automatique (liste de plus de 8 options, ou recherche serveur). */
  readonly recherchable = input<boolean | null>(null);
  /** Recherche côté serveur (voir sourceLieux, Referentiels.source…). */
  readonly source = input<SourceOptions | null>(null);
  readonly taille = input<'sm' | null>(null);

  readonly idListe = `lr-choix-${++compteur}`;
  private static readonly MAX = 200;
  private static readonly DELAI = 250;

  readonly valeur = signal<IdOption | null>(null);
  readonly ouvert = signal(false);
  readonly recherche = signal('');
  readonly actif = signal(-1);
  readonly desactive = signal(false);
  readonly chargement = signal(false);
  readonly erreur = signal(false);
  readonly pos = signal<{ top: number | null; bottom: number | null; left: number; width: number }>({ top: 0, bottom: null, left: 0, width: 0 });

  /** Réponse du serveur et texte auquel elle correspond. */
  private readonly trouvees = signal<{ terme: string; options: Option[] } | null>(null);
  /** Dernière option choisie, pour garder son libellé si elle n'est pas dans [options] (recherche serveur). */
  private readonly memo = signal<Option | null>(null);
  private minuterie: ReturnType<typeof setTimeout> | null = null;
  private requete = 0;

  private readonly bouton = viewChild<ElementRef<HTMLButtonElement>>('bouton');
  private readonly champ = viewChild<ElementRef<HTMLInputElement>>('champ');

  readonly avecRecherche = computed(() => this.recherchable() ?? (!!this.source() || this.options().length > 8));

  readonly choisie = computed(() => {
    const v = this.valeur();
    if (v === null) return null;
    const m = this.memo();
    return this.options().find((o) => o.id === v) ?? this.trouvees()?.options.find((o) => o.id === v) ?? (m?.id === v ? m : null);
  });

  private readonly correspondantes = computed(() => {
    const t = this.trouvees();
    const terme = this.recherche().trim();
    // Réponse du serveur à jour : prise telle quelle (elle peut porter sur des champs non affichés).
    if (t && t.terme === terme) return t.options;
    const mots = plier(terme).split(/\s+/).filter(Boolean);
    const base = t?.options ?? this.options();
    if (!mots.length) return base;
    return base.filter((o) => {
      const texte = plier(`${o.libelle} ${o.detail ?? ''}`);
      return mots.every((m) => texte.includes(m));
    });
  });
  readonly filtrees = computed(() => this.correspondantes().slice(0, ChoixRechercheComponent.MAX));
  readonly reste = computed(() => Math.max(0, this.correspondantes().length - ChoixRechercheComponent.MAX));

  private readonly injector = inject(Injector);
  private onChange: (v: IdOption | null) => void = () => undefined;
  private onTouched: () => void = () => undefined;

  constructor(private readonly hote: ElementRef<HTMLElement>) {}

  writeValue(v: IdOption | null | undefined): void { this.valeur.set(v ?? null); }
  registerOnChange(fn: (v: IdOption | null) => void): void { this.onChange = fn; }
  registerOnTouched(fn: () => void): void { this.onTouched = fn; }
  setDisabledState(d: boolean): void { this.desactive.set(d); }

  basculer(): void { this.ouvert() ? this.fermer() : this.ouvrir(); }

  private ouvrir(): void {
    const r = this.bouton()!.nativeElement.getBoundingClientRect();
    const enHaut = window.innerHeight - r.bottom < 340 && r.top > window.innerHeight - r.bottom;
    const width = Math.min(Math.max(r.width, this.avecRecherche() ? 256 : 160), 448);
    const left = Math.max(8, Math.min(r.left, window.innerWidth - width - 8));
    this.pos.set(enHaut ? { top: null, bottom: window.innerHeight - r.top + 4, left, width } : { top: r.bottom + 4, bottom: null, left, width });
    window.addEventListener('scroll', this.surDefilement, true);
    window.addEventListener('resize', this.surRedim);
    window.addEventListener('keydown', this.surToucheMenu, true);
    this.recherche.set('');
    this.trouvees.set(null);
    this.erreur.set(false);
    this.ouvert.set(true);
    if (this.source()) this.interroger('');
    const i = this.filtrees().findIndex((o) => o.id === this.valeur());
    this.actif.set(i >= 0 || this.vide() ? i : 0);
    afterNextRender(
      () => {
        this.champ()?.nativeElement.focus();
        this.defiler();
      },
      { injector: this.injector },
    );
  }

  fermer(rendreFocus = false): void {
    if (!this.ouvert()) return;
    this.ouvert.set(false);
    this.annulerMinuterie();
    this.requete++;
    this.chargement.set(false);
    window.removeEventListener('scroll', this.surDefilement, true);
    window.removeEventListener('resize', this.surRedim);
    window.removeEventListener('keydown', this.surToucheMenu, true);
    this.onTouched();
    if (rendreFocus) this.bouton()?.nativeElement.focus();
  }

  choisir(id: IdOption | null): void {
    const change = id !== this.valeur();
    this.memo.set(id === null ? null : (this.filtrees().find((o) => o.id === id) ?? null));
    this.valeur.set(id);
    this.fermer(true);
    if (change) this.onChange(id);
  }

  saisir(e: Event): void {
    this.recherche.set((e.target as HTMLInputElement).value);
    this.actif.set(this.filtrees().length ? 0 : -1);
    if (this.source()) {
      this.annulerMinuterie();
      this.minuterie = setTimeout(() => this.interroger(this.recherche().trim()), ChoixRechercheComponent.DELAI);
    }
  }

  /** Envoie la recherche au serveur ; une réponse arrivée après une recherche plus récente est ignorée. */
  private interroger(terme: string): void {
    const source = this.source();
    if (!source) return;
    const n = ++this.requete;
    this.chargement.set(true);
    source(terme).then(
      (options) => {
        if (n !== this.requete) return;
        this.trouvees.set({ terme, options });
        this.erreur.set(false);
        this.chargement.set(false);
        const i = this.filtrees().findIndex((o) => o.id === this.valeur());
        this.actif.set(terme ? (this.filtrees().length ? 0 : -1) : i);
      },
      () => {
        if (n !== this.requete) return;
        this.erreur.set(true);
        this.chargement.set(false);
      },
    );
  }

  private annulerMinuterie(): void {
    if (this.minuterie) clearTimeout(this.minuterie);
    this.minuterie = null;
  }

  toucheBouton(e: KeyboardEvent): void {
    if (!this.ouvert()) {
      if (e.key === 'ArrowDown' || e.key === 'ArrowUp' || e.key === 'Enter' || e.key === ' ') {
        e.preventDefault();
        this.ouvrir();
      } else if (this.lettre(e) && this.avecRecherche()) {
        // Taper une lettre sur le bouton ouvre la liste et commence la recherche.
        e.preventDefault();
        this.ouvrir();
        this.ajouter(e.key);
      }
      return;
    }
    if (this.avecRecherche()) {
      // Frappes arrivées avant que le champ ait le focus : elles s'ajoutent à la recherche.
      if (this.lettre(e)) {
        e.preventDefault();
        this.ajouter(e.key);
      }
      return;
    }
    // Liste courte sans champ de recherche : le focus reste sur le bouton.
    if (this.lettre(e) && e.key !== ' ') {
      e.preventDefault();
      this.allerALettre(e.key);
    } else {
      this.naviguer(e);
    }
  }

  naviguer(e: KeyboardEvent): void {
    const n = this.filtrees().length;
    const min = this.vide() ? -1 : 0;
    switch (e.key) {
      case 'ArrowDown':
        e.preventDefault();
        this.actif.set(Math.min(n - 1, this.actif() + 1));
        this.defiler();
        break;
      case 'ArrowUp':
        e.preventDefault();
        this.actif.set(Math.max(min, this.actif() - 1));
        this.defiler();
        break;
      case 'Home':
        if (!this.avecRecherche()) { e.preventDefault(); this.actif.set(min); this.defiler(); }
        break;
      case 'End':
        if (!this.avecRecherche()) { e.preventDefault(); this.actif.set(n - 1); this.defiler(); }
        break;
      case 'Enter':
      case ' ':
        if (e.key === ' ' && this.avecRecherche()) break;
        e.preventDefault();
        if (this.actif() >= 0 && this.actif() < n) this.choisir(this.filtrees()[this.actif()].id);
        else if (this.vide()) this.choisir(null);
        break;
      case 'Escape':
        // Ferme le menu seulement, pas la fenêtre modale qui le contient.
        e.preventDefault();
        e.stopPropagation();
        this.fermer(true);
        break;
      case 'Tab':
        this.fermer();
        break;
    }
  }

  private lettre(e: KeyboardEvent): boolean {
    return e.key.length === 1 && !e.ctrlKey && !e.metaKey && !e.altKey;
  }

  private ajouter(c: string): void {
    this.recherche.update((r) => r + c);
    this.actif.set(this.filtrees().length ? 0 : -1);
    if (this.source()) {
      this.annulerMinuterie();
      this.minuterie = setTimeout(() => this.interroger(this.recherche().trim()), ChoixRechercheComponent.DELAI);
    }
  }

  /** Liste sans recherche : une lettre va à l'option suivante qui commence par elle (comme un <select>). */
  private allerALettre(c: string): void {
    const l = plier(c);
    const opts = this.filtrees();
    for (let k = 1; k <= opts.length; k++) {
      const i = (this.actif() + k + opts.length) % opts.length;
      if (plier(opts[i].libelle).startsWith(l)) {
        this.actif.set(i);
        this.defiler();
        return;
      }
    }
  }

  /** La page défile sous le menu (fixe) : on le ferme, sauf si c'est la liste elle-même qui défile. */
  private readonly surDefilement = (e: Event) => {
    if (!this.hote.nativeElement.contains(e.target as Node)) this.fermer();
  };
  private readonly surRedim = () => this.fermer();
  /**
   * Échap et flèches dans le menu, captés sur window avant le gestionnaire de Bootstrap (posé en capture sur
   * document pour tout « .dropdown-menu », il plante faute de bouton Bootstrap associé).
   */
  private readonly surToucheMenu = (e: KeyboardEvent) => {
    if (!['Escape', 'ArrowUp', 'ArrowDown'].includes(e.key)) return;
    const menu = this.hote.nativeElement.querySelector('.lr-choix-menu');
    if (!menu?.contains(e.target as Node)) return;
    e.stopPropagation();
    this.naviguer(e);
  };

  ngOnDestroy(): void { this.fermer(); }

  private defiler(): void {
    if (this.actif() >= 0) document.getElementById(`${this.idListe}-${this.actif()}`)?.scrollIntoView({ block: 'nearest' });
  }

  @HostListener('document:mousedown', ['$event'])
  clicDehors(e: MouseEvent): void {
    if (this.ouvert() && !this.hote.nativeElement.contains(e.target as Node)) this.fermer();
  }
}
