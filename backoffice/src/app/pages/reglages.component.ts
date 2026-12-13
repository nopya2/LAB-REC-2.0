import { Component, OnInit, inject, signal } from '@angular/core';
import { NgTemplateOutlet } from '@angular/common';
import { FormsModule } from '@angular/forms';
import { ApiService } from '../core/api.service';
import { Reglage } from '../core/models';
import { Toasts } from '../ui/toasts';

/** Seuils de la reconnaissance et paramètres du comptage. */
@Component({
  selector: 'lr-reglages',
  standalone: true,
  imports: [NgTemplateOutlet, FormsModule],
  template: `
    <div class="page-header d-print-none">
      <div class="container-xl">
        <div class="row g-2 align-items-center">
          <div class="col">
            <div class="page-pretitle">Administration</div>
            <h2 class="page-title">Réglages</h2>
          </div>
          <div class="col-auto ms-auto">
            <div class="btn-list">
              <button class="btn" (click)="parDefaut()"><i class="ti ti-restore icon"></i>Valeurs par défaut</button>
              <button class="btn btn-primary" (click)="enregistrer()"><i class="ti ti-device-floppy icon"></i>Enregistrer</button>
            </div>
          </div>
        </div>
      </div>
    </div>

    <div class="page-body">
      <div class="container-xl">
        <div class="row row-cards">
          <div class="col-lg-8">
            <div class="card mb-3">
              <div class="card-header"><h3 class="card-title"><i class="ti ti-ear me-2"></i>Reconnaissance</h3></div>
              <div class="card-body">
                <p class="text-secondary">
                  Une fenêtre de 12 s est reconnue si au moins <em>score minimal</em> empreintes s'alignent sur le même décalage
                  <strong>et</strong> si ce score vaut au moins <em>marge</em> fois celui de la 2ᵉ œuvre. Monter ces valeurs réduit
                  les fausses reconnaissances, mais en manque davantage dans le bruit.
                </p>
                @for (r of groupe('match.'); track r.cle) { <ng-container *ngTemplateOutlet="champ; context: { $implicit: r }" /> }
              </div>
            </div>
            <div class="card">
              <div class="card-header"><h3 class="card-title"><i class="ti ti-sum me-2"></i>Comptage des diffusions</h3></div>
              <div class="card-body">
                @for (r of groupe('comptage.'); track r.cle) { <ng-container *ngTemplateOutlet="champ; context: { $implicit: r }" /> }
              </div>
            </div>
            <div class="card mt-3">
              <div class="card-header"><h3 class="card-title"><i class="ti ti-file-invoice me-2"></i>Facturation des redevances</h3></div>
              <div class="card-body">
                <p class="text-secondary">
                  L'échéance d'un avis suit sa date d'émission du délai indiqué. Passé l'échéance, chaque mois entamé ajoute des pénalités
                  sur le principal restant dû, plafonnées à un pourcentage du montant de l'avis.
                </p>
                @for (r of groupe('facturation.'); track r.cle) { <ng-container *ngTemplateOutlet="champ; context: { $implicit: r }" /> }
              </div>
            </div>
            <div class="card mt-3">
              <div class="card-header"><h3 class="card-title"><i class="ti ti-arrows-split-2 me-2"></i>Répartition aux ayants droit</h3></div>
              <div class="card-body">
                <p class="text-secondary">Frais de gestion retenus sur l'encaissé avant répartition. Une répartition déjà calculée garde le taux de son calcul.</p>
                @for (r of groupe('repartition.'); track r.cle) { <ng-container *ngTemplateOutlet="champ; context: { $implicit: r }" /> }
              </div>
            </div>
            <div class="card mt-3">
              <div class="card-header"><h3 class="card-title"><i class="ti ti-heartbeat me-2"></i>Surveillance des appareils</h3></div>
              <div class="card-body">
                <p class="text-secondary">
                  Chaque téléphone en écoute envoie un signal de vie par minute. Sans signal pendant ce délai, il passe « inactif »
                  et une alerte s'affiche en temps réel dans le backoffice. Un arrêt volontaire de l'écoute ne déclenche pas d'alerte.
                </p>
                @for (r of groupe('surveillance.'); track r.cle) { <ng-container *ngTemplateOutlet="champ; context: { $implicit: r }" /> }
              </div>
            </div>
          </div>
          <div class="col-lg-4">
            <div class="card">
              <div class="card-body">
                <h3 class="card-title">Calibration</h3>
                <p class="text-secondary">
                  Valeurs initiales (score 15, marge 2) choisies sur un banc d'essai : sur de vrais titres joués dans un bar
                  simulé, 100 % des fenêtres de musique reconnues à 0 dB et aucune fenêtre de brouhaha reconnue.
                </p>
                <p class="text-secondary mb-0">À recalibrer pendant le pilote, sur des enregistrements faits dans de vrais lieux (voir docs/fingerprint-spec.md).</p>
              </div>
              <div class="card-footer text-secondary small">Version de l'algorithme d'empreinte : {{ algo() }}</div>
            </div>
          </div>
        </div>
      </div>
    </div>

    <ng-template #champ let-r>
      <div class="row g-2 align-items-center mb-3">
        <div class="col-md-4">
          <input type="number" class="form-control" [id]="r.cle" [min]="r.min" [max]="r.max" [step]="r.type === 'int' ? 1 : 0.1" [(ngModel)]="valeurs[r.cle]"
                 [class.is-invalid]="valeurs[r.cle] < r.min || valeurs[r.cle] > r.max" />
        </div>
        <div class="col-md-8">
          <label class="fw-medium d-block" [for]="r.cle">{{ r.libelle }}</label>
          <div class="text-secondary small"><code>{{ r.cle }}</code> · de {{ r.min }} à {{ r.max }} · défaut {{ r.defaut }}</div>
        </div>
      </div>
    </ng-template>
  `,
})
export class ReglagesComponent implements OnInit {
  private readonly api = inject(ApiService);
  private readonly toasts = inject(Toasts);
  readonly reglages = signal<Reglage[]>([]);
  readonly algo = signal(0);
  valeurs: Record<string, number> = {};

  ngOnInit(): void {
    this.charger();
  }

  groupe(prefixe: string): Reglage[] {
    return this.reglages().filter((r) => r.cle.startsWith(prefixe));
  }

  async charger(): Promise<void> {
    try {
      const r = await this.api.reglages();
      this.reglages.set(r.reglages);
      this.algo.set(r.algoVersion);
      this.valeurs = Object.fromEntries(r.reglages.map((x) => [x.cle, x.valeur]));
    } catch (e) {
      this.toasts.erreur(e);
    }
  }

  parDefaut(): void {
    this.valeurs = Object.fromEntries(this.reglages().map((x) => [x.cle, x.defaut]));
  }

  async enregistrer(): Promise<void> {
    try {
      const r = await this.api.enregistrerReglages(this.valeurs);
      this.reglages.set(r.reglages);
      this.toasts.succes('Réglages enregistrés : appliqués dès la prochaine fenêtre reçue.');
    } catch (e) {
      this.toasts.erreur(e);
    }
  }
}
