import { Component, ElementRef, HostListener, Injector, OnDestroy, afterNextRender, computed, forwardRef, inject, input, signal, viewChild } from '@angular/core';
import { ControlValueAccessor, NG_VALUE_ACCESSOR } from '@angular/forms';
import { AyantDroit, Lieu, Oeuvre, TYPES_LIEU } from '../core/models';

export interface Option {
  id: number;
  libelle: string;
  /** Texte secondaire (type, ville, artiste…), affiché en gris et pris en compte dans la recherche. */
  detail?: string | null;
}

/** Lieux → options (« Bar · Libreville » en détail, cherchable). */
export const optionsLieux = (lieux: Lieu[]): Option[] =>
  lieux.map((l) => ({ id: l.id, libelle: l.nom, detail: [TYPES_LIEU[l.type] ?? l.type, l.ville].filter(Boolean).join(' · ') }));

/** Ayants droit → options (nature et code IPI en détail, cherchables). */
export const optionsAyants = (ayants: AyantDroit[]): Option[] =>
  ayants.map((a) => ({ id: a.id, libelle: a.nom, detail: [a.nature === 'societe' ? 'Société' : 'Personne', a.codeIpi ? 'IPI ' + a.codeIpi : null].filter(Boolean).join(' · ') }));

/** Œuvres → options (artiste et ISRC en détail, cherchables). */
export const optionsOeuvres = (oeuvres: Oeuvre[]): Option[] =>
  oeuvres.map((o) => ({ id: o.id, libelle: o.titre, detail: [o.artiste, o.isrc].filter(Boolean).join(' · ') }));

let compteur = 0;

/** Sans accents ni majuscules, pour une recherche tolérante (« liberte » trouve « Liberté »). */
const plier = (s: string) => s.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase();

/**
 * Liste déroulante avec champ de recherche (combobox ARIA), à utiliser avec [(ngModel)] à la place d'un <select>
 * quand la liste est longue (lieux, œuvres). La valeur est l'id de l'option, ou null pour « tous ».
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
        [id]="inputId()"
        [disabled]="desactive()"
        [attr.aria-label]="ariaLabel()"
        aria-haspopup="listbox"
        [attr.aria-expanded]="ouvert()"
        (click)="basculer()"
        (keydown)="toucheBouton($event)"
      >
        @if (choisie(); as o) { {{ o.libelle }} } @else { <span class="text-secondary-emphasis">{{ tous() }}</span> }
      </button>
      @if (ouvert()) {
        <div class="dropdown-menu show lr-choix-menu" [style.top.px]="pos().top" [style.bottom.px]="pos().bottom" [style.left.px]="pos().left" [style.width.px]="pos().width">
          <div class="px-2 pb-2">
            <div class="input-icon">
              <span class="input-icon-addon"><i class="ti ti-search"></i></span>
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
                (keydown)="toucheChamp($event)"
                autocomplete="off"
              />
            </div>
          </div>
          <div class="lr-choix-liste" role="listbox" [id]="idListe">
            @if (vide()) {
              <button type="button" role="option" class="dropdown-item" [class.active]="actif() === -1 && valeur() === null" [attr.aria-selected]="valeur() === null" (click)="choisir(null)">
                {{ tous() }}
              </button>
            }
            @for (o of filtrees(); track o.id; let i = $index) {
              <button
                type="button"
                role="option"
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
              <div class="dropdown-item-text text-secondary small">Aucun résultat pour « {{ recherche() }} »</div>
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
    .lr-choix-menu { position: fixed; min-width: 16rem; max-width: 28rem; padding-top: .5rem; z-index: 1080; margin: 0; }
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

  readonly idListe = `lr-choix-${++compteur}`;
  private static readonly MAX = 200;

  readonly valeur = signal<number | null>(null);
  readonly ouvert = signal(false);
  readonly recherche = signal('');
  readonly actif = signal(-1);
  readonly desactive = signal(false);
  readonly pos = signal<{ top: number | null; bottom: number | null; left: number; width: number }>({ top: 0, bottom: null, left: 0, width: 0 });

  private readonly bouton = viewChild<ElementRef<HTMLButtonElement>>('bouton');
  private readonly champ = viewChild<ElementRef<HTMLInputElement>>('champ');

  readonly choisie = computed(() => this.options().find((o) => o.id === this.valeur()) ?? null);
  private readonly correspondantes = computed(() => {
    const mots = plier(this.recherche().trim()).split(/\s+/).filter(Boolean);
    if (!mots.length) return this.options();
    return this.options().filter((o) => {
      const texte = plier(`${o.libelle} ${o.detail ?? ''}`);
      return mots.every((m) => texte.includes(m));
    });
  });
  readonly filtrees = computed(() => this.correspondantes().slice(0, ChoixRechercheComponent.MAX));
  readonly reste = computed(() => Math.max(0, this.correspondantes().length - ChoixRechercheComponent.MAX));

  private readonly injector = inject(Injector);
  private onChange: (v: number | null) => void = () => undefined;
  private onTouched: () => void = () => undefined;

  constructor(private readonly hote: ElementRef<HTMLElement>) {}

  writeValue(v: number | null): void { this.valeur.set(v ?? null); }
  registerOnChange(fn: (v: number | null) => void): void { this.onChange = fn; }
  registerOnTouched(fn: () => void): void { this.onTouched = fn; }
  setDisabledState(d: boolean): void { this.desactive.set(d); }

  basculer(): void { this.ouvert() ? this.fermer() : this.ouvrir(); }

  private ouvrir(): void {
    const r = this.bouton()!.nativeElement.getBoundingClientRect();
    const enHaut = window.innerHeight - r.bottom < 340 && r.top > window.innerHeight - r.bottom;
    const width = Math.min(Math.max(r.width, 256), 448);
    const left = Math.max(8, Math.min(r.left, window.innerWidth - width - 8));
    this.pos.set(enHaut ? { top: null, bottom: window.innerHeight - r.top + 4, left, width } : { top: r.bottom + 4, bottom: null, left, width });
    window.addEventListener('scroll', this.surDefilement, true);
    window.addEventListener('resize', this.surRedim);
    this.recherche.set('');
    this.ouvert.set(true);
    const i = this.filtrees().findIndex((o) => o.id === this.valeur());
    this.actif.set(i);
    afterNextRender(
      () => {
        this.champ()?.nativeElement.focus();
        if (i >= 0) document.getElementById(`${this.idListe}-${i}`)?.scrollIntoView({ block: 'nearest' });
      },
      { injector: this.injector },
    );
  }

  fermer(rendreFocus = false): void {
    if (!this.ouvert()) return;
    this.ouvert.set(false);
    window.removeEventListener('scroll', this.surDefilement, true);
    window.removeEventListener('resize', this.surRedim);
    this.onTouched();
    if (rendreFocus) this.bouton()?.nativeElement.focus();
  }

  choisir(id: number | null): void {
    const change = id !== this.valeur();
    this.valeur.set(id);
    this.fermer(true);
    if (change) this.onChange(id);
  }

  saisir(e: Event): void {
    this.recherche.set((e.target as HTMLInputElement).value);
    this.actif.set(this.filtrees().length ? 0 : -1);
  }

  toucheBouton(e: KeyboardEvent): void {
    if (!this.ouvert() && (e.key === 'ArrowDown' || e.key === 'Enter' || e.key === ' ')) {
      e.preventDefault();
      this.ouvrir();
    } else if (e.key.length === 1 && !e.ctrlKey && !e.metaKey && !e.altKey) {
      // Taper une lettre sur le bouton ouvre la liste et commence la recherche.
      // Les frappes arrivées avant que le champ ait le focus s'ajoutent (pas de remise à zéro).
      e.preventDefault();
      if (!this.ouvert()) this.ouvrir();
      this.recherche.update((r) => r + e.key);
      this.actif.set(this.filtrees().length ? 0 : -1);
    }
  }

  toucheChamp(e: KeyboardEvent): void {
    const n = this.filtrees().length;
    switch (e.key) {
      case 'ArrowDown':
        e.preventDefault();
        this.actif.set(Math.min(n - 1, this.actif() + 1));
        this.defiler();
        break;
      case 'ArrowUp':
        e.preventDefault();
        this.actif.set(Math.max(this.vide() ? -1 : 0, this.actif() - 1));
        this.defiler();
        break;
      case 'Enter':
        e.preventDefault();
        if (this.actif() >= 0) this.choisir(this.filtrees()[this.actif()].id);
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

  /** La page défile sous le menu (fixe) : on le ferme, sauf si c'est la liste elle-même qui défile. */
  private readonly surDefilement = (e: Event) => {
    if (!this.hote.nativeElement.contains(e.target as Node)) this.fermer();
  };
  private readonly surRedim = () => this.fermer();

  ngOnDestroy(): void { this.fermer(); }

  private defiler(): void {
    if (this.actif() >= 0) document.getElementById(`${this.idListe}-${this.actif()}`)?.scrollIntoView({ block: 'nearest' });
  }

  @HostListener('document:mousedown', ['$event'])
  clicDehors(e: MouseEvent): void {
    if (this.ouvert() && !this.hote.nativeElement.contains(e.target as Node)) this.fermer();
  }
}
