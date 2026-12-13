import { AfterViewInit, Component, ElementRef, OnDestroy, effect, input, viewChild } from '@angular/core';
import * as L from 'leaflet';
import { Lieu, StatLieu, TYPES_LIEU } from '../core/models';

/**
 * Carte des lieux (OpenStreetMap). Rayon des cercles ∝ √diffusions (l'aire code la
 * quantité) ; un lieu sans diffusion sur la période apparaît en gris.
 */
@Component({
  selector: 'lr-carte-lieux',
  standalone: true,
  template: `<div #carte class="carte-lieux"></div>`,
  styles: `.carte-lieux { height: 360px; border-radius: 8px; z-index: 0; }`,
})
export class CarteLieuxComponent implements AfterViewInit, OnDestroy {
  readonly stats = input<StatLieu[]>([]);
  readonly lieux = input<Lieu[]>([]);
  private readonly el = viewChild.required<ElementRef<HTMLDivElement>>('carte');
  private carte?: L.Map;
  private calque = L.layerGroup();

  constructor() {
    effect(() => this.dessiner(this.stats(), this.lieux()));
  }

  ngAfterViewInit(): void {
    this.carte = L.map(this.el().nativeElement, { scrollWheelZoom: false }).setView([0.41, 9.46], 12) // Libreville;
    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
      maxZoom: 19,
      attribution: '&copy; contributeurs OpenStreetMap',
    }).addTo(this.carte);
    this.calque.addTo(this.carte);
    this.dessiner(this.stats(), this.lieux());
  }

  ngOnDestroy(): void {
    this.carte?.remove();
  }

  private dessiner(stats: StatLieu[], lieux: Lieu[]): void {
    if (!this.carte) {
      return;
    }
    this.calque.clearLayers();
    const parId = new Map(stats.map((s) => [s.lieuId, s]));
    const max = Math.max(1, ...stats.map((s) => s.diffusions));
    const points: L.LatLngExpression[] = [];
    for (const l of lieux) {
      if (l.latitude == null || l.longitude == null) {
        continue;
      }
      const s = parId.get(l.id);
      const n = s?.diffusions ?? 0;
      const rayon = n > 0 ? 6 + 18 * Math.sqrt(n / max) : 5;
      L.circleMarker([l.latitude, l.longitude], {
        radius: rayon,
        color: '#ffffff',
        weight: 2,
        fillColor: n > 0 ? '#1259a8' : '#9aa5b1',
        fillOpacity: n > 0 ? 0.85 : 0.6,
      })
        .bindTooltip(`<strong>${echapper(l.nom)}</strong><br>${TYPES_LIEU[l.type] ?? l.type}${l.ville ? ' · ' + echapper(l.ville) : ''}<br>${n} diffusion(s)${s ? ', ' + s.oeuvres + ' oeuvre(s)' : ''}`)
        .addTo(this.calque);
      points.push([l.latitude, l.longitude]);
    }
    if (points.length > 0) {
      this.carte.fitBounds(L.latLngBounds(points).pad(0.25), { maxZoom: 14 });
    }
  }
}

function echapper(s: string): string {
  return s.replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]!);
}
