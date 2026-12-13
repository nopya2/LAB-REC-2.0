"""Assemble des pages JPEG en planches. Usage : python planche.py <préfixe> <par planche> <colonnes>"""
import sys, glob
from PIL import Image
prefixe, n, cols = sys.argv[1], int(sys.argv[2]), int(sys.argv[3])
pages = sorted(glob.glob(prefixe + '-*.jpg'))
pages = [p for p in pages if '-planche' not in p]
for k in range(0, len(pages), n):
    imgs = [Image.open(p) for p in pages[k:k+n]]
    w, h = imgs[0].size
    rows = (len(imgs) + cols - 1) // cols
    planche = Image.new('RGB', (cols * w + (cols + 1) * 10, rows * h + (rows + 1) * 10), (120, 120, 120))
    for j, im in enumerate(imgs):
        planche.paste(im, (10 + (j % cols) * (w + 10), 10 + (j // cols) * (h + 10)))
    out = f"{prefixe}-planche{k // n + 1}.jpg"
    planche.save(out, quality=85); print(out, planche.size)
