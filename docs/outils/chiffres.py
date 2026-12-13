"""Lit les valeurs recalculées du classeur et écrit chiffres.json pour la présentation."""
import json, re, sys
from openpyxl import load_workbook
xlsx = sys.argv[1]
cel = json.load(open(xlsx + ".cellules.json", encoding="utf-8"))
wb = load_workbook(xlsx, data_only=True)
def v(r):
    m = re.match(r"'?(.+?)'?!\$?([A-Z]+)\$?(\d+)$", r)
    return wb[m.group(1)][f"{m.group(2)}{m.group(3)}"].value
def lire(val):
    if isinstance(val, dict): return {k: lire(x) for k, x in val.items()}
    if isinstance(val, list): return [lire(x) for x in val]
    return v(val)
out = lire(cel)
json.dump(out, open(sys.argv[2], "w", encoding="utf-8"), ensure_ascii=False, indent=1)
print(json.dumps(out, ensure_ascii=False))
