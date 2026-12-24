import { AfterViewInit, Component, ElementRef, OnDestroy, effect, input, output, viewChild } from '@angular/core';
import * as L from 'leaflet';

/** Centre de Libreville : vue de départ quand le lieu n'a pas encore de position. */
const LIBREVILLE: L.LatLngTuple = [0.4162, 9.4673];

/**
 * Carte pour choisir la position d'un lieu : un clic place le repère, qu'on peut ensuite faire glisser.
 * Fonctionne sans HTTPS, contrairement à la géolocalisation du navigateur.
 */
@Component({
  selector: 'lr-choix-position',
  standalone: true,
  template: `<div #carte class="lr-choix-position" aria-label="Carte : cliquez pour placer le lieu"></div>`,
  styles: `.lr-choix-position { height: 260px; border-radius: var(--tblr-border-radius); border: 1px solid var(--tblr-border-color); z-index: 0; cursor: crosshair; }`,
})
export class ChoixPositionComponent implements AfterViewInit, OnDestroy {
  readonly latitude = input<number | null>(null);
  readonly longitude = input<number | null>(null);
  readonly choisie = output<{ latitude: number; longitude: number }>();

  private readonly el = viewChild.required<ElementRef<HTMLDivElement>>('carte');
  private carte?: L.Map;
  private repere?: L.Marker;

  constructor() {
    // Coordonnées saisies à la main ou par « Ma position » : le repère suit.
    effect(() => {
      const lat = this.latitude(), lng = this.longitude();
      if (!this.carte || lat === null || lng === null || Number.isNaN(lat) || Number.isNaN(lng)) return;
      this.placer([lat, lng]);
      this.carte.panTo([lat, lng]);
    });
  }

  ngAfterViewInit(): void {
    const lat = this.latitude(), lng = this.longitude();
    const connue = lat !== null && lng !== null;
    this.carte = L.map(this.el().nativeElement, { scrollWheelZoom: true, attributionControl: true })
      .setView(connue ? [lat, lng] : LIBREVILLE, connue ? 17 : 13);
    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 19, attribution: '&copy; contributeurs OpenStreetMap' }).addTo(this.carte);
    if (connue) this.placer([lat, lng]);
    this.carte.on('click', (e: L.LeafletMouseEvent) => {
      this.placer(e.latlng);
      this.emettre(e.latlng);
    });
    setTimeout(() => this.carte?.invalidateSize(), 0);
  }

  private placer(pos: L.LatLngExpression): void {
    if (this.repere) {
      this.repere.setLatLng(pos);
      return;
    }
    const icone = L.divIcon({
      className: '',
      html: '<div style="width:22px;height:22px;border-radius:50%;background:#e8731a;border:3px solid #fff;box-shadow:0 1px 4px rgba(0,0,0,.4)"></div>',
      iconSize: [22, 22],
      iconAnchor: [11, 11],
    });
    this.repere = L.marker(pos, { draggable: true, icon: icone, keyboard: false }).addTo(this.carte!);
    this.repere.on('dragend', () => this.emettre(this.repere!.getLatLng()));
  }

  private emettre(p: L.LatLng): void {
    this.choisie.emit({ latitude: +p.lat.toFixed(6), longitude: +p.lng.toFixed(6) });
  }

  ngOnDestroy(): void {
    this.carte?.remove();
  }
}
