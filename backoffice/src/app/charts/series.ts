import { StatPeriode } from '../core/models';
import { Point } from './colonnes.component';

/** Série quotidienne complétée par des zéros entre du et au (dates AAAA-MM-JJ incluses), pour lr-colonnes. */
export function joursCompletes(serie: StatPeriode[], du: string, au: string): Point[] {
  const fmtLong = new Intl.DateTimeFormat('fr-FR', { dateStyle: 'full', timeZone: 'UTC' });
  const valeurs = new Map(serie.map((p) => [p.periode.slice(0, 10), p.diffusions]));
  const pts: Point[] = [];
  for (let t = Date.parse(du + 'T00:00:00Z'); t <= Date.parse(au + 'T00:00:00Z') && pts.length < 400; t += 86400_000) {
    const d = new Date(t);
    pts.push({ libelle: fmtLong.format(d), court: `${d.getUTCDate()}/${d.getUTCMonth() + 1}`, valeur: valeurs.get(d.toISOString().slice(0, 10)) ?? 0 });
  }
  return pts;
}
