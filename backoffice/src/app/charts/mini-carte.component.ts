import { AfterViewInit, Component, ElementRef, OnDestroy, effect, input, viewChild } from '@angular/core';
import * as L from 'leaflet';

/** Petite carte d'un seul lieu (fiche du lieu) : un repère, pas d'interaction superflue. */
@Component({
  selector: 'lr-mini-carte',
  standalone: true,
  template: `<div #carte class="lr-mini-carte" role="img" [attr.aria-label]="'Position : ' + latitude() + ', ' + longitude()"></div>`,
  styles: `.lr-mini-carte { height: 180px; border-radius: var(--tblr-border-radius); border: 1px solid var(--tblr-border-color); z-index: 0; }`,
})
export class MiniCarteComponent implements AfterViewInit, OnDestroy {
  readonly latitude = input.required<number>();
  readonly longitude = input.required<number>();
  private readonly el = viewChild.required<ElementRef<HTMLDivElement>>('carte');
  private carte?: L.Map;
  private repere?: L.CircleMarker;

  constructor() {
    effect(() => {
      const pos: L.LatLngExpression = [this.latitude(), this.longitude()];
      this.repere?.setLatLng(pos);
      this.carte?.setView(pos, this.carte.getZoom());
    });
  }

  ngAfterViewInit(): void {
    const pos: L.LatLngExpression = [this.latitude(), this.longitude()];
    this.carte = L.map(this.el().nativeElement, { scrollWheelZoom: false, zoomControl: false, attributionControl: true }).setView(pos, 16);
    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 19, attribution: '&copy; contributeurs OpenStreetMap' }).addTo(this.carte);
    L.control.zoom({ position: 'topright' }).addTo(this.carte);
    this.repere = L.circleMarker(pos, { radius: 9, color: '#ffffff', weight: 2, fillColor: '#e8731a', fillOpacity: 1 }).addTo(this.carte);
    setTimeout(() => this.carte?.invalidateSize(), 0);
  }

  ngOnDestroy(): void {
    this.carte?.remove();
  }
}
