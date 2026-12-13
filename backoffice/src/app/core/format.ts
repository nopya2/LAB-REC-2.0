import { MoyenPaiement, Periodicite, StatutAvis, StatutIndexation } from './models';

const nombre = new Intl.NumberFormat('fr-FR', { maximumFractionDigits: 2 });

/** « 52 500 XAF » (décimales seulement si nécessaires). */
export function montant(v: number | null | undefined, devise = 'XAF'): string {
  return v === null || v === undefined ? '—' : `${nombre.format(v)} ${devise}`;
}

/** « 52 500 » sans devise. */
export function chiffre(v: number | null | undefined): string {
  return v === null || v === undefined ? '—' : nombre.format(v);
}

/** « 2026-11-05 » ou ISO → « 05/11/2026 » (dates calendaires, sans fuseau). */
export function jour(v: string | null | undefined): string {
  if (!v) return '—';
  const [a, m, j] = v.slice(0, 10).split('-');
  return `${j}/${m}/${a}`;
}

const MOIS = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];

/** Libellé d'une période de facturation : « novembre 2026 », « 3e trimestre 2026 », « année 2026 ». */
export function periode(debut: string, periodicite: Periodicite): string {
  const a = debut.slice(0, 4);
  const m = Number(debut.slice(5, 7));
  if (periodicite === 'trimestrielle') return `${Math.floor((m - 1) / 3) + 1}e trimestre ${a}`;
  if (periodicite === 'annuelle') return `année ${a}`;
  return `${MOIS[m - 1]} ${a}`;
}

export function moisLibelle(code: string): string {
  const [a, m] = code.split('-');
  return `${MOIS[Number(m) - 1]} ${a}`;
}

export const STATUTS_AVIS: Record<StatutAvis, { libelle: string; classe: string; icone: string }> = {
  a_emettre: { libelle: 'À émettre', classe: 'bg-secondary-lt', icone: 'ti-file-pencil' },
  emis: { libelle: 'Émis', classe: 'bg-primary-lt', icone: 'ti-send' },
  paye_partiellement: { libelle: 'Payé partiellement', classe: 'bg-orange-lt', icone: 'ti-progress' },
  paye: { libelle: 'Payé', classe: 'bg-green-lt', icone: 'ti-circle-check' },
  en_retard: { libelle: 'En retard', classe: 'bg-red-lt', icone: 'ti-alert-triangle' },
  annule: { libelle: 'Annulé', classe: 'bg-secondary-lt text-decoration-line-through', icone: 'ti-ban' },
};

export const MOYENS_PAIEMENT: Record<MoyenPaiement, string> = { especes: 'Espèces', mobile_money: 'Mobile money', virement: 'Virement' };

export const MODES_CALCUL: Record<string, string> = { forfait: 'Forfait', criteres: 'Selon des critères', diffusion: 'À la diffusion', mixte: 'Mixte (minimum + diffusions)' };

export const PERIODICITES: Record<Periodicite, string> = { mensuelle: 'Mensuelle', trimestrielle: 'Trimestrielle', annuelle: 'Annuelle' };

export const CRITERES: Record<string, string> = { surface_m2: 'Surface (m²)', nb_places: 'Nombre de places', zone: 'Zone (quartier ou ville)', categorie: 'Catégorie' };

export const STATUTS_INDEXATION: Record<StatutIndexation, { libelle: string; badge: string; icone: string }> = {
  sans_audio: { libelle: 'Sans audio', badge: 'bg-secondary-lt', icone: 'ti-music-off' },
  en_attente: { libelle: 'En attente', badge: 'bg-yellow-lt', icone: 'ti-clock' },
  en_cours: { libelle: 'Indexation…', badge: 'bg-yellow-lt', icone: 'ti-loader-2' },
  indexee: { libelle: 'Indexée', badge: 'bg-green-lt', icone: 'ti-circle-check' },
  erreur: { libelle: 'Erreur', badge: 'bg-red-lt', icone: 'ti-alert-circle' },
};
