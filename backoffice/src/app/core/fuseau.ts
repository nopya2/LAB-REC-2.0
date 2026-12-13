/**
 * Fuseau du pays d'exploitation (Gabon : Africa/Libreville, UTC+1, sans heure d'été).
 * Doit correspondre à APP_FUSEAU côté serveur : les filtres « du/au » et les statistiques par
 * jour/heure s'y entendent, et les dates s'y affichent quel que soit le fuseau du navigateur.
 */
export const FUSEAU = 'Africa/Libreville';
/** Décalage pour le DatePipe d'Angular. */
export const DECALAGE_FUSEAU = '+0100';

const fmtJour = new Intl.DateTimeFormat('en-CA', { timeZone: FUSEAU, year: 'numeric', month: '2-digit', day: '2-digit' });

/** Date du jour (AAAA-MM-JJ) dans le fuseau du pays, pour un instant donné. */
export function jourLocal(d: Date = new Date()): string {
  return fmtJour.format(d);
}

/** Décalage ISO 8601 du fuseau (Gabon : +01:00 toute l'année). */
const DECALAGE_ISO = DECALAGE_FUSEAU.replace(/(\d{2})(\d{2})$/, '$1:$2');

/**
 * Instant UTC (ISO, suffixe Z) du début de la journée `jour` (AAAA-MM-JJ) à l'heure du pays,
 * éventuellement décalée de `plusJours` jours. Le « Z » évite le « + » mal encodé dans une URL.
 */
export function debutJourLocal(jour: string, plusJours = 0): string {
  return new Date(Date.parse(`${jour}T00:00:00${DECALAGE_ISO}`) + plusJours * 86_400_000).toISOString();
}
