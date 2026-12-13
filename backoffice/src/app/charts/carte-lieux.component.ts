import {
  AfterViewInit, Component, DestroyRef, ElementRef, HostListener, NgZone, OnDestroy, ViewEncapsulation, computed, effect, inject, input, output, signal, untracked, viewChild,
} from '@angular/core';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import { Router } from '@angular/router';
import * as L from 'leaflet';
import { STATUTS_AVIS, montant } from '../core/format';
import { DonneesCarte, EtatAppareil, EtatTelephoneLieu, LieuCarte, TYPES_LIEU } from '../core/models';
import { TempsReelService } from '../core/temps-reel.service';

export type CoucheCarte = 'diffusions' | 'couverture' | 'impayes' | 'telephones';

interface Categorie { cle: string; libelle: string; couleur: string; icone: string; contour?: boolean }

/** Couleurs de la charte (Bleu Estuaire) et couleurs d'état Tabler, toujours accompagnées d'un libellé. */
const BLEU = '#1259a8';
const GRIS = '#9aa5b1';
const VERT = '#2fb344';
const JAUNE = '#f59f00';
const ORANGE = '#f76707';
const ROUGE = '#d63939';
const ARDOISE = '#667382';

const COUCHES: { cle: CoucheCarte; libelle: string; icone: string; aide: string }[] = [
  { cle: 'diffusions', libelle: 'Diffusions', icone: 'ti-playlist', aide: 'Taille des cercles proportionnelle au nombre de diffusions sur la période.' },
  { cle: 'couverture', libelle: 'Couverture', icone: 'ti-clock-check', aide: 'Heures écoutées / heures d\'ouverture sur la période.' },
  { cle: 'impayes', libelle: 'Impayés', icone: 'ti-receipt', aide: 'Taille des cercles proportionnelle au montant restant dû à ce jour.' },
  { cle: 'telephones', libelle: 'Téléphones', icone: 'ti-device-mobile', aide: 'État des téléphones d\'écoute, mis à jour en direct.' },
];

const CATEGORIES: Record<CoucheCarte, Categorie[]> = {
  diffusions: [
    { cle: 'avec', libelle: 'Avec diffusions', couleur: BLEU, icone: 'ti-playlist' },
    { cle: 'sans', libelle: 'Aucune diffusion', couleur: GRIS, icone: 'ti-minus' },
  ],
  couverture: [
    { cle: 'bien', libelle: '90 % et plus', couleur: VERT, icone: 'ti-circle-check' },
    { cle: 'partielle', libelle: '60 à 90 %', couleur: JAUNE, icone: 'ti-alert-circle' },
    { cle: 'faible', libelle: 'Moins de 60 %', couleur: ROUGE, icone: 'ti-alert-triangle' },
    { cle: 'sans', libelle: 'Horaires non renseignés', couleur: GRIS, icone: 'ti-clock-off' },
  ],
  impayes: [
    { cle: 'retard', libelle: 'En retard', couleur: ROUGE, icone: 'ti-alert-triangle' },
    { cle: 'du', libelle: 'Reste dû', couleur: ORANGE, icone: 'ti-progress' },
    { cle: 'ajour', libelle: 'À jour', couleur: VERT, icone: 'ti-circle-check' },
    { cle: 'sans', libelle: 'Aucun avis', couleur: GRIS, icone: 'ti-file-off' },
  ],
  telephones: [
    { cle: 'actif', libelle: 'En écoute', couleur: VERT, icone: 'ti-ear' },
    { cle: 'inactif', libelle: 'Inactif (plus de signal)', couleur: ROUGE, icone: 'ti-wifi-off' },
    { cle: 'arrete', libelle: 'Écoute arrêtée', couleur: ARDOISE, icone: 'ti-player-pause' },
    { cle: 'inconnu', libelle: 'Jamais suivi', couleur: '#b3bdc8', icone: 'ti-help' },
    { cle: 'aucun', libelle: 'Pas de téléphone', couleur: '#ffffff', icone: 'ti-device-mobile-off', contour: true },
  ],
};

/** Ordre de gravité pour la couleur d'une grappe : la pire catégorie l'emporte. */
const GRAVITE: Record<CoucheCarte, string[]> = {
  diffusions: ['avec', 'sans'],
  couverture: ['faible', 'partielle', 'bien', 'sans'],
  impayes: ['retard', 'du', 'ajour', 'sans'],
  telephones: ['inactif', 'arrete', 'inconnu', 'aucun', 'actif'],
};

const ETATS_APPAREIL: Record<EtatAppareil, string> = { actif: 'En écoute', inactif: 'Inactif', arrete: 'Écoute arrêtée', inconnu: 'Jamais suivi' };

/** Distance (px) en dessous de laquelle deux lieux sont regroupés ; plus de regroupement à partir du zoom 17. */
const RAYON_GRAPPE_PX = 46;
const ZOOM_SANS_GRAPPE = 17;

/**
 * Carte des lieux (OpenStreetMap) du tableau de bord : quatre couches (diffusions, couverture, impayés,
 * téléphones), regroupement des lieux proches, fiche au clic avec liens vers les pages filtrées, plein écran.
 * L'état des téléphones suit les événements temps réel (Mercure).
 */
@Component({
  selector: 'lr-carte-lieux',
  standalone: true,
  // Les marqueurs et les fiches sont créés par Leaflet, hors du gabarit : styles globaux, préfixés « lr-carte ».
  encapsulation: ViewEncapsulation.None,
  template: `
    <div #cadre class="lr-carte" [class.lr-carte-plein]="pleinEcranCss()">
      <div class="lr-carte-barre">
        <div class="btn-group btn-group-sm" role="group" aria-label="Couche affichée">
          @for (c of couches; track c.cle) {
            <button type="button" class="btn btn-sm" [class.active]="couche() === c.cle" [attr.aria-pressed]="couche() === c.cle" (click)="couche.set(c.cle)">
              <i class="ti {{ c.icone }} me-1"></i>{{ c.libelle }}
            </button>
          }
        </div>
        <span class="text-secondary small d-none d-lg-inline">{{ aide() }}</span>
        <button type="button" class="btn btn-sm btn-icon ms-auto" (click)="basculerPleinEcran()" [attr.aria-label]="pleinEcran() ? 'Quitter le plein écran' : 'Plein écran'" [title]="pleinEcran() ? 'Quitter le plein écran (Échap)' : 'Plein écran'">
          <i class="ti" [class.ti-maximize]="!pleinEcran()" [class.ti-minimize]="pleinEcran()"></i>
        </button>
      </div>
      <div class="lr-carte-zone">
        <div #carte class="lr-carte-fond" role="region" aria-label="Carte des lieux"></div>
        <div class="lr-carte-legende card card-sm">
          <div class="card-body p-2">
            @if (couche() === 'couverture' && donnees() && !donnees()!.couvertureCalculee) {
              <div class="small text-secondary">Période de plus de 92 jours : couverture non calculée.</div>
            } @else {
              @for (c of legende(); track c.cle) {
                <div class="d-flex align-items-center gap-2 small">
                  <span class="lr-carte-pastille" [style.background]="c.couleur" [class.lr-carte-pastille-contour]="c.contour"></span>
                  <span class="flex-fill">{{ c.libelle }}</span>
                  <span class="text-secondary">{{ c.nombre }}</span>
                </div>
              }
            }
            @if (sansPosition().length) {
              <div class="small text-secondary mt-1 pt-1 border-top" [title]="nomsSansPosition()">
                <i class="ti ti-map-pin-off me-1"></i>{{ sansPosition().length }} lieu(x) sans coordonnées
                <a href="/lieux" (click)="$event.preventDefault(); aller('/lieux')">compléter</a>
              </div>
            }
          </div>
        </div>
      </div>
    </div>
  `,
  styles: `
    .lr-carte { display: flex; flex-direction: column; background: var(--tblr-bg-surface); border-radius: 0 0 8px 8px; }
    .lr-carte-barre { display: flex; align-items: center; gap: .75rem; padding: .5rem .75rem; border-bottom: 1px solid var(--tblr-border-color); flex-wrap: wrap; }
    .lr-carte-zone { position: relative; }
    .lr-carte-fond { height: clamp(480px, 65vh, 680px); border-radius: 0 0 8px 8px; z-index: 0; }
    .lr-carte:fullscreen, .lr-carte.lr-carte-plein { border-radius: 0; }
    .lr-carte:fullscreen .lr-carte-zone, .lr-carte.lr-carte-plein .lr-carte-zone { flex: 1; }
    .lr-carte:fullscreen .lr-carte-fond, .lr-carte.lr-carte-plein .lr-carte-fond { height: 100%; border-radius: 0; }
    .lr-carte.lr-carte-plein { position: fixed; inset: 0; z-index: 1040; }
    .lr-carte-legende { position: absolute; left: .75rem; bottom: 1.75rem; z-index: 500; min-width: 12rem; max-width: 16rem; box-shadow: var(--tblr-box-shadow); }
    .lr-carte-pastille { width: .8rem; height: .8rem; border-radius: 50%; flex: none; border: 2px solid #fff; box-shadow: 0 0 0 1px rgba(0,0,0,.15); }
    .lr-carte-pastille-contour { border-color: #667382; border-style: dashed; }
    .lr-carte-fond .leaflet-interactive:focus:not(:focus-visible) { outline: none; }
    .lr-carte-grappe { display: flex; align-items: center; justify-content: center; border-radius: 50%; color: #fff; font-weight: 700; font-size: .8rem;
      border: 3px solid #fff; box-shadow: 0 0 0 2px var(--c), 0 1px 4px rgba(0,0,0,.3); background: var(--c); cursor: pointer; }
    .lr-carte-grappe.clair { color: #182433; }
    .lr-carte-fiche { min-width: 15rem; font-family: var(--tblr-font-sans-serif); }
    .lr-carte-fiche h4 { margin: 0; font-size: .95rem; }
    .lr-carte-fiche .ligne { display: flex; gap: .5rem; justify-content: space-between; padding: .2rem 0; border-top: 1px solid var(--tblr-border-color-translucent); }
    .lr-carte-fiche .ligne span:first-child { color: var(--tblr-secondary); }
    .lr-carte-fiche .liens { display: flex; flex-wrap: wrap; gap: .25rem; margin-top: .5rem; }
    .lr-carte-fiche .liens button { font-size: .75rem; padding: .15rem .45rem; }
    .lr-carte-fiche .tel { display: flex; align-items: center; gap: .35rem; }
    .lr-carte-liste button { display: block; width: 100%; text-align: left; border: 0; background: none; padding: .2rem 0; color: var(--tblr-link-color); }
    .leaflet-popup-content { margin: .75rem .9rem; }
  `,
})
export class CarteLieuxComponent implements AfterViewInit, OnDestroy {
  readonly donnees = input<DonneesCarte | null>(null);
  /** Lieu choisi dans le filtre du tableau de bord : centré et mis en évidence. */
  readonly selection = input<number | null>(null);
  /** Période du tableau de bord, reprise dans les liens de la fiche. */
  readonly du = input<string | null>(null);
  readonly au = input<string | null>(null);
  /** Un téléphone inconnu de la carte vient d'être enrôlé : les données sont à recharger. */
  readonly perimee = output<void>();

  readonly couches = COUCHES;
  readonly couche = signal<CoucheCarte>('diffusions');
  readonly pleinEcran = signal(false);
  /** Repli quand l'API Fullscreen n'est pas disponible. */
  readonly pleinEcranCss = signal(false);

  /** Copie locale des lieux, mise à jour par les événements temps réel. */
  private readonly lieux = signal<LieuCarte[]>([]);
  readonly aide = computed(() => COUCHES.find((c) => c.cle === this.couche())!.aide);
  readonly sansPosition = computed(() => this.lieux().filter((l) => l.latitude == null || l.longitude == null));
  readonly nomsSansPosition = computed(() => this.sansPosition().map((l) => l.nom).join(', '));
  readonly legende = computed(() => {
    const couche = this.couche();
    const places = this.lieux().filter((l) => l.latitude != null && l.longitude != null);
    return CATEGORIES[couche].map((c) => ({ ...c, nombre: places.filter((l) => this.categorie(l, couche) === c.cle).length }));
  });

  private readonly el = viewChild.required<ElementRef<HTMLDivElement>>('carte');
  private readonly cadre = viewChild.required<ElementRef<HTMLDivElement>>('cadre');
  private readonly router = inject(Router);
  private readonly zone = inject(NgZone);
  private carte?: L.Map;
  private readonly calque = L.layerGroup();
  private dejaCadree = false;
  private readonly surPleinEcran = () => {
    const actif = document.fullscreenElement === this.cadre().nativeElement;
    this.pleinEcran.set(actif);
    this.apresRedimension();
  };

  constructor() {
    effect(() => {
      const d = this.donnees();
      untracked(() => {
        this.lieux.set(d ? d.lieux.map((l) => ({ ...l, appareils: [...l.appareils] })) : []);
      });
    });
    effect(() => {
      this.lieux();
      this.couche();
      untracked(() => this.dessiner());
    });
    effect(() => {
      const id = this.selection();
      untracked(() => this.centrerSur(id));
    });
    inject(TempsReelService).evenements$.pipe(takeUntilDestroyed(inject(DestroyRef))).subscribe((e) => {
      const lieux = this.lieux();
      const lieu = lieux.find((l) => l.appareils.some((a) => a.id === e.appareil.id));
      if (!lieu) {
        if (e.type === 'enrole') this.perimee.emit();
        return;
      }
      const appareils = e.type === 'revoque'
        ? lieu.appareils.filter((a) => a.id !== e.appareil.id)
        : lieu.appareils.map((a) => (a.id === e.appareil.id ? { ...a, etat: e.appareil.etat, dernierSignal: e.date } : a));
      this.lieux.set(lieux.map((l) => (l === lieu ? { ...l, appareils, etatTelephone: etatGlobal(appareils) } : l)));
    });
  }

  ngAfterViewInit(): void {
    this.carte = L.map(this.el().nativeElement, { scrollWheelZoom: false }).setView([0.41, 9.46], 12); // Libreville
    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 19, attribution: '&copy; contributeurs OpenStreetMap' }).addTo(this.carte);
    this.calque.addTo(this.carte);
    this.carte.on('zoomend', () => this.dessiner());
    document.addEventListener('fullscreenchange', this.surPleinEcran);
    this.dessiner();
  }

  ngOnDestroy(): void {
    document.removeEventListener('fullscreenchange', this.surPleinEcran);
    this.carte?.remove();
  }

  basculerPleinEcran(): void {
    const cadre = this.cadre().nativeElement;
    if (document.fullscreenEnabled) {
      if (document.fullscreenElement) void document.exitFullscreen();
      else void cadre.requestFullscreen();
      return;
    }
    this.pleinEcranCss.update((v) => !v);
    this.pleinEcran.set(this.pleinEcranCss());
    this.apresRedimension();
  }

  aller(url: string): void {
    if (document.fullscreenElement) void document.exitFullscreen();
    this.pleinEcranCss.set(false);
    void this.router.navigateByUrl(url);
  }

  private apresRedimension(): void {
    // En plein écran, la molette zoome : la page ne défile plus sous la carte.
    if (this.pleinEcran()) this.carte?.scrollWheelZoom.enable();
    else this.carte?.scrollWheelZoom.disable();
    setTimeout(() => this.carte?.invalidateSize(), 50);
  }

  /** Repli CSS : Échap quitte le plein écran (le mode natif le gère seul). */
  @HostListener('document:keydown.escape')
  echap(): void {
    if (this.pleinEcranCss()) {
      this.pleinEcranCss.set(false);
      this.pleinEcran.set(false);
      this.apresRedimension();
    }
  }

  // ---------------------------------------------------------------- dessin

  private dessiner(): void {
    const carte = this.carte;
    if (!carte) return;
    this.calque.clearLayers();
    const couche = this.couche();
    const places = this.lieux().filter((l) => l.latitude != null && l.longitude != null);
    if (!places.length) return;

    if (!this.dejaCadree) {
      this.dejaCadree = true;
      carte.fitBounds(L.latLngBounds(places.map((l) => [l.latitude!, l.longitude!] as L.LatLngTuple)).pad(0.15), { maxZoom: 15, animate: false });
      // fitBounds déclenche zoomend, qui redessine.
      if (this.selection()) setTimeout(() => this.centrerSur(this.selection()));
      return;
    }

    const max = this.maxValeur(places, couche);
    for (const g of this.grappes(places, carte)) {
      if (g.length === 1) this.marqueurLieu(g[0], couche, max).addTo(this.calque);
      else this.marqueurGrappe(g, couche).addTo(this.calque);
    }
  }

  /** Regroupement glouton en pixels au zoom courant ; les lieux les plus « lourds » servent d'ancres. */
  private grappes(places: LieuCarte[], carte: L.Map): LieuCarte[][] {
    if (carte.getZoom() >= ZOOM_SANS_GRAPPE) return places.map((l) => [l]);
    const tries = [...places].sort((a, b) => b.diffusions - a.diffusions);
    const groupes: { centre: L.Point; membres: LieuCarte[] }[] = [];
    for (const l of tries) {
      const p = carte.latLngToLayerPoint([l.latitude!, l.longitude!]);
      const g = groupes.find((x) => x.centre.distanceTo(p) < RAYON_GRAPPE_PX);
      if (g) g.membres.push(l);
      else groupes.push({ centre: p, membres: [l] });
    }
    return groupes.map((g) => g.membres);
  }

  private maxValeur(places: LieuCarte[], couche: CoucheCarte): number {
    if (couche === 'diffusions') return Math.max(1, ...places.map((l) => l.diffusions));
    if (couche === 'impayes') return Math.max(1, ...places.map((l) => l.redevance.reste));
    return 1;
  }

  private marqueurLieu(l: LieuCarte, couche: CoucheCarte, max: number): L.CircleMarker {
    const cat = CATEGORIES[couche].find((c) => c.cle === this.categorie(l, couche))!;
    const choisi = l.id === this.selection();
    let rayon = couche === 'telephones' ? 10 : 9;
    if (couche === 'diffusions') rayon = l.diffusions > 0 ? 6 + 18 * Math.sqrt(l.diffusions / max) : 5;
    if (couche === 'impayes') rayon = l.redevance.reste > 0 ? 6 + 18 * Math.sqrt(l.redevance.reste / max) : 6;
    const m = L.circleMarker([l.latitude!, l.longitude!], {
      radius: rayon,
      // Pas de téléphone : disque blanc à contour pointillé ardoise, lisible sur le fond de carte.
      color: choisi ? '#182433' : cat.contour ? ARDOISE : '#ffffff',
      weight: choisi ? 4 : cat.contour ? 2.5 : 2,
      dashArray: cat.contour ? '3 3' : undefined,
      fillColor: cat.couleur,
      fillOpacity: cat.cle === 'sans' ? 0.6 : 0.88,
    });
    m.bindTooltip(`${echapper(l.nom)} · ${echapper(this.resumeCouche(l, couche))}`, { direction: 'top', offset: [0, -rayon] });
    m.bindPopup(() => this.fiche(l.id), { maxWidth: 340, minWidth: 240 });
    return m;
  }

  private marqueurGrappe(membres: LieuCarte[], couche: CoucheCarte): L.Marker {
    const ordre = GRAVITE[couche];
    const pire = membres.map((l) => this.categorie(l, couche)).sort((a, b) => ordre.indexOf(a) - ordre.indexOf(b))[0];
    const cat = CATEGORIES[couche].find((c) => c.cle === pire)!;
    const taille = Math.min(56, 30 + 4 * Math.sqrt(membres.length));
    const lat = membres.reduce((s, l) => s + l.latitude!, 0) / membres.length;
    const lng = membres.reduce((s, l) => s + l.longitude!, 0) / membres.length;
    const contenu = document.createElement('div');
    contenu.className = 'lr-carte-grappe' + (cat.contour || cat.cle === 'inconnu' ? ' clair' : '');
    contenu.style.setProperty('--c', cat.contour ? '#e6e9ee' : cat.couleur);
    contenu.style.width = contenu.style.height = `${taille}px`;
    contenu.textContent = String(membres.length);
    const m = L.marker([lat, lng], {
      icon: L.divIcon({ html: contenu, className: '', iconSize: [taille, taille] }),
      keyboard: true,
      title: `${membres.length} lieux`,
    });
    const noms = membres.slice(0, 6).map((l) => echapper(l.nom)).join('<br>') + (membres.length > 6 ? `<br>et ${membres.length - 6} autre(s)…` : '');
    m.bindTooltip(`<strong>${membres.length} lieux</strong> — ${echapper(cat.libelle.toLowerCase())} au pire<br>${noms}`, { direction: 'top' });
    m.on('click', () => {
      const bornes = L.latLngBounds(membres.map((l) => [l.latitude!, l.longitude!] as L.LatLngTuple));
      const carte = this.carte!;
      // Lieux au même endroit (ou zoom maximal atteint) : liste cliquable au lieu d'un zoom sans effet.
      if (carte.getBoundsZoom(bornes) <= carte.getZoom() || bornes.getNorthEast().equals(bornes.getSouthWest())) {
        L.popup({ maxWidth: 300 }).setLatLng([lat, lng]).setContent(this.listeGrappe(membres)).openOn(carte);
      } else {
        carte.fitBounds(bornes.pad(0.3), { maxZoom: ZOOM_SANS_GRAPPE });
      }
    });
    return m;
  }

  private centrerSur(id: number | null): void {
    const carte = this.carte;
    const l = id === null ? undefined : this.lieux().find((x) => x.id === id);
    if (!carte || !l || l.latitude == null || l.longitude == null) {
      this.dessiner();
      return;
    }
    carte.setView([l.latitude, l.longitude], Math.max(carte.getZoom(), ZOOM_SANS_GRAPPE));
    carte.once('moveend', () => L.popup({ maxWidth: 340, minWidth: 240, offset: [0, -6] }).setLatLng([l.latitude!, l.longitude!]).setContent(this.fiche(l.id)).openOn(carte));
  }

  // ---------------------------------------------------------------- catégories et textes

  private categorie(l: LieuCarte, couche: CoucheCarte): string {
    switch (couche) {
      case 'diffusions':
        return l.diffusions > 0 ? 'avec' : 'sans';
      case 'couverture': {
        const t = l.couverture?.taux;
        if (t == null) return 'sans';
        return t >= 0.9 ? 'bien' : t >= 0.6 ? 'partielle' : 'faible';
      }
      case 'impayes':
        if (l.redevance.nbRetard > 0) return 'retard';
        if (l.redevance.reste > 0) return 'du';
        return l.redevance.dernierAvis ? 'ajour' : 'sans';
      case 'telephones':
        return l.etatTelephone;
    }
  }

  private resumeCouche(l: LieuCarte, couche: CoucheCarte): string {
    const devise = this.donnees()?.devise ?? 'XAF';
    switch (couche) {
      case 'diffusions':
        return `${l.diffusions} diffusion(s)`;
      case 'couverture':
        return l.couverture?.taux != null ? `couverture ${Math.round(l.couverture.taux * 100)} %` : 'horaires non renseignés';
      case 'impayes':
        return l.redevance.reste > 0 ? `${montant(l.redevance.reste, devise)} dû` : l.redevance.dernierAvis ? 'à jour' : 'aucun avis';
      case 'telephones':
        return CATEGORIES.telephones.find((c) => c.cle === l.etatTelephone)!.libelle.toLowerCase();
    }
  }

  /** Fiche du lieu, construite à l'ouverture (état des téléphones à jour) et sans HTML injecté. */
  private fiche(id: number): HTMLElement {
    const l = this.lieux().find((x) => x.id === id)!;
    const devise = this.donnees()?.devise ?? 'XAF';
    const racine = el('div', 'lr-carte-fiche');
    racine.append(el('h4', '', l.nom));
    racine.append(el('div', 'text-secondary small mb-2', [TYPES_LIEU[l.type] ?? l.type, l.quartier, l.ville].filter(Boolean).join(' · ')));

    const ligne = (libelle: string, valeur: string | Node) => {
      const d = el('div', 'ligne small');
      d.append(el('span', '', libelle));
      const v = el('span', 'text-end');
      v.append(valeur);
      d.append(v);
      racine.append(d);
    };
    ligne('Diffusions comptées', `${l.diffusions} · ${l.oeuvres} œuvre(s)`);
    if (!this.donnees()?.couvertureCalculee) ligne('Couverture', 'période trop longue');
    else if (l.couverture?.taux != null) {
      const h = (m: number) => `${Math.round(m / 6) / 10} h`;
      ligne('Couverture', `${Math.round(l.couverture.taux * 100)} % (${h(l.couverture.minutesCouvertes)} / ${h(l.couverture.minutesOuverture)})`);
    } else ligne('Couverture', 'horaires non renseignés');

    const r = l.redevance;
    if (r.reste > 0) {
      const v = el('span', '', `${montant(r.reste, devise)} · ${r.nbImpayes} avis`);
      if (r.nbRetard > 0) v.append(' ', el('span', 'badge bg-red-lt', `${r.nbRetard} en retard`));
      ligne('Reste dû', v);
    } else ligne('Reste dû', r.dernierAvis ? 'à jour' : 'aucun avis');
    if (r.dernierAvis) {
      const s = STATUTS_AVIS[r.dernierAvis.statut];
      const v = el('span', '');
      v.append(`${r.dernierAvis.numero ?? 'brouillon'} `, el('span', `badge ${s.classe}`, s.libelle));
      ligne('Dernier avis', v);
    }

    if (!l.appareils.length) ligne('Téléphone', 'aucun');
    for (const a of l.appareils) {
      const cat = CATEGORIES.telephones.find((c) => c.cle === a.etat)!;
      const v = el('span', 'tel');
      const pastille = el('span', 'lr-carte-pastille');
      pastille.style.background = cat.couleur;
      v.append(pastille, `${ETATS_APPAREIL[a.etat]}${a.dernierSignal ? ' · ' + ilYA(a.dernierSignal) : ''}`);
      ligne(a.nom, v);
    }

    const liens = el('div', 'liens');
    const bouton = (libelle: string, icone: string, url: string) => {
      const b = el('button', 'btn btn-sm');
      b.type = 'button';
      b.append(el('i', `ti ${icone} me-1`), libelle);
      b.addEventListener('click', () => this.zone.run(() => this.aller(url)));
      liens.append(b);
    };
    const periode = new URLSearchParams({ lieu: String(l.id), ...(this.du() ? { du: this.du()! } : {}), ...(this.au() ? { au: this.au()! } : {}) });
    bouton('Fiche du lieu', 'ti-building-store', `/lieux/${l.id}`);
    bouton('Diffusions', 'ti-playlist', `/diffusions?${periode}`);
    bouton('Avis', 'ti-receipt', `/redevances/avis?lieu=${l.id}`);
    bouton('Couverture', 'ti-clock-check', `/couverture?lieu=${l.id}`);
    if (l.appareils.length) bouton('Téléphones', 'ti-device-mobile', '/appareils');
    racine.append(liens);
    return racine;
  }

  private listeGrappe(membres: LieuCarte[]): HTMLElement {
    const racine = el('div', 'lr-carte-liste');
    racine.append(el('div', 'fw-bold mb-1', `${membres.length} lieux à cet endroit`));
    for (const l of membres) {
      const b = el('button', '', l.nom);
      b.type = 'button';
      b.addEventListener('click', () => {
        this.carte!.closePopup();
        L.popup({ maxWidth: 340, minWidth: 240 }).setLatLng([l.latitude!, l.longitude!]).setContent(this.fiche(l.id)).openOn(this.carte!);
      });
      racine.append(b);
    }
    return racine;
  }
}

/** Même règle que le serveur (CarteLieux::etatGlobal). */
export function etatGlobal(appareils: { etat: EtatAppareil }[]): EtatTelephoneLieu {
  if (!appareils.length) return 'aucun';
  for (const e of ['actif', 'inactif', 'arrete'] as const) if (appareils.some((a) => a.etat === e)) return e;
  return 'inconnu';
}

function el<K extends keyof HTMLElementTagNameMap>(tag: K, classe: string, texte?: string): HTMLElementTagNameMap[K] {
  const e = document.createElement(tag);
  if (classe) e.className = classe;
  if (texte !== undefined) e.textContent = texte;
  return e;
}

function ilYA(iso: string): string {
  const s = Math.max(0, Math.round((Date.now() - new Date(iso).getTime()) / 1000));
  if (s < 90) return 'à l\'instant';
  if (s < 3600) return `il y a ${Math.round(s / 60)} min`;
  if (s < 86400) return `il y a ${Math.round(s / 3600)} h`;
  return `il y a ${Math.round(s / 86400)} j`;
}

function echapper(s: string): string {
  return s.replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]!);
}
