import { Component, computed, forwardRef, input, signal } from '@angular/core';
import { ControlValueAccessor, NG_VALUE_ACCESSOR } from '@angular/forms';

let compteur = 0;

/** Sans accents ni majuscules, pour une recherche tolérante (« nzeng » trouve « Nzeng-Ayong »). */
const plier = (s: string) => s.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase();

export interface Suggestion {
  valeur: string;
  /** Texte secondaire (ex. « 3 lieux »), affiché en gris. */
  detail?: string | null;
}

/**
 * Champ texte libre avec suggestions (valeurs déjà saisies), dans le style des autres listes du backoffice :
 * on peut choisir une suggestion ou taper une nouvelle valeur. Remplace un <datalist> natif.
 */
@Component({
  selector: 'lr-saisie-suggeree',
  standalone: true,
  providers: [{ provide: NG_VALUE_ACCESSOR, useExisting: forwardRef(() => SaisieSuggereeComponent), multi: true }],
  template: `
    <div class="lr-suggeree">
      <input
        type="text"
        class="form-control"
        role="combobox"
        aria-autocomplete="list"
        autocomplete="off"
        [id]="inputId()"
        [attr.aria-expanded]="ouvert() && filtrees().length > 0"
        [attr.aria-controls]="idListe"
        [attr.aria-activedescendant]="actif() >= 0 ? idListe + '-' + actif() : null"
        [placeholder]="placeholder()"
        [value]="valeur()"
        [disabled]="desactive()"
        [attr.maxlength]="maxlength()"
        (input)="saisir($event)"
        (focus)="ouvrir()"
        (blur)="quitter()"
        (keydown)="touche($event)"
      />
      @if (ouvert() && filtrees().length) {
        <div class="dropdown-menu show lr-suggeree-menu" role="listbox" [id]="idListe">
          <div class="dropdown-header">{{ titre() }}</div>
          @for (s of filtrees(); track s.valeur; let i = $index) {
            <button
              type="button"
              role="option"
              tabindex="-1"
              class="dropdown-item d-flex align-items-center"
              [id]="idListe + '-' + i"
              [class.active]="actif() === i"
              [attr.aria-selected]="actif() === i"
              (mousedown)="$event.preventDefault()"
              (click)="choisir(s.valeur)"
              (mouseenter)="actif.set(i)"
            >
              <span class="text-truncate">{{ s.valeur }}</span>
              @if (s.detail) { <span class="ms-auto ps-3 small text-secondary text-nowrap">{{ s.detail }}</span> }
            </button>
          }
        </div>
      }
    </div>
  `,
  styles: `
    :host { display: block; }
    .lr-suggeree { position: relative; }
    .lr-suggeree-menu { position: absolute; top: calc(100% + 4px); left: 0; right: 0; max-height: 16rem; overflow-y: auto; margin: 0; z-index: 1080; }
    .lr-suggeree-menu .dropdown-item.active .text-secondary { color: inherit !important; opacity: .8; }
  `,
})
export class SaisieSuggereeComponent implements ControlValueAccessor {
  readonly suggestions = input<Suggestion[]>([]);
  readonly placeholder = input('');
  readonly titre = input('Suggestions');
  readonly inputId = input<string | null>(null);
  readonly maxlength = input<number | null>(null);

  readonly idListe = `lr-suggeree-${++compteur}`;
  readonly valeur = signal('');
  readonly ouvert = signal(false);
  readonly actif = signal(-1);
  readonly desactive = signal(false);

  /** Suggestions qui contiennent le texte saisi (toutes si le champ est vide), sans la valeur exacte déjà saisie. */
  readonly filtrees = computed(() => {
    const t = plier(this.valeur().trim());
    return this.suggestions()
      .filter((s) => !t || (plier(s.valeur).includes(t) && plier(s.valeur) !== t))
      .slice(0, 12);
  });

  private onChange: (v: string) => void = () => undefined;
  private onTouched: () => void = () => undefined;

  writeValue(v: string | null): void { this.valeur.set(v ?? ''); }
  registerOnChange(fn: (v: string) => void): void { this.onChange = fn; }
  registerOnTouched(fn: () => void): void { this.onTouched = fn; }
  setDisabledState(d: boolean): void { this.desactive.set(d); }

  ouvrir(): void {
    this.ouvert.set(true);
    this.actif.set(-1);
  }

  quitter(): void {
    this.ouvert.set(false);
    this.onTouched();
  }

  saisir(e: Event): void {
    this.valeur.set((e.target as HTMLInputElement).value);
    this.onChange(this.valeur());
    this.ouvert.set(true);
    this.actif.set(-1);
  }

  choisir(v: string): void {
    this.valeur.set(v);
    this.onChange(v);
    this.ouvert.set(false);
  }

  touche(e: KeyboardEvent): void {
    const n = this.filtrees().length;
    if (!this.ouvert() || !n) {
      if (e.key === 'ArrowDown') this.ouvrir();
      return;
    }
    switch (e.key) {
      case 'ArrowDown':
        e.preventDefault();
        this.actif.set((this.actif() + 1) % n);
        this.defiler();
        break;
      case 'ArrowUp':
        e.preventDefault();
        this.actif.set(this.actif() <= 0 ? n - 1 : this.actif() - 1);
        this.defiler();
        break;
      case 'Enter':
        if (this.actif() >= 0) {
          e.preventDefault();
          this.choisir(this.filtrees()[this.actif()].valeur);
        }
        break;
      case 'Escape':
        // Ferme les suggestions seulement, pas la fenêtre modale qui contient le champ.
        e.preventDefault();
        e.stopPropagation();
        this.ouvert.set(false);
        break;
    }
  }

  private defiler(): void {
    document.getElementById(`${this.idListe}-${this.actif()}`)?.scrollIntoView({ block: 'nearest' });
  }
}
