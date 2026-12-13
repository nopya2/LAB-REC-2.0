"""Rend chaque page d'un PDF en JPEG pour le contrôle visuel. Usage : python pdf-vers-png.py <pdf> <préfixe> [dpi]"""
import sys
import pymupdf

pdf, prefixe = sys.argv[1], sys.argv[2]
dpi = int(sys.argv[3]) if len(sys.argv) > 3 else 70
doc = pymupdf.open(pdf)
for n, page in enumerate(doc, 1):
    page.get_pixmap(dpi=dpi).save(f"{prefixe}-{n:02d}.jpg")
print(len(doc), "pages")
