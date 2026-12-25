"""Genera iconos y pantallas de arranque de Android a partir de los iconos de la app (calendar/assets). Uso: python3 make-icons.py"""
from PIL import Image
import glob, os
here = os.path.dirname(os.path.abspath(__file__))
res = os.path.join(here, 'android/app/src/main/res')
icon = Image.open(os.path.join(here, '../calendar/assets/app-512.png')).convert('RGBA')
mask = Image.open(os.path.join(here, '../calendar/assets/app-maskable-512.png')).convert('RGBA')
BG = mask.getpixel((4, 4))
for d, s in {'mdpi': 48, 'hdpi': 72, 'xhdpi': 96, 'xxhdpi': 144, 'xxxhdpi': 192}.items():
    p = os.path.join(res, 'mipmap-' + d)
    icon.resize((s, s), Image.LANCZOS).save(os.path.join(p, 'ic_launcher.png'))
    icon.resize((s, s), Image.LANCZOS).save(os.path.join(p, 'ic_launcher_round.png'))
    f = s * 108 // 48  # capa adaptable: 108 dp, el dibujo en los 72 dp centrales
    fg = Image.new('RGBA', (f, f), (0, 0, 0, 0)); m = mask.resize((f * 72 // 108, f * 72 // 108), Image.LANCZOS)
    fg.paste(m, ((f - m.width) // 2, (f - m.height) // 2)); fg.save(os.path.join(p, 'ic_launcher_foreground.png'))
for f in glob.glob(os.path.join(res, 'drawable*/splash.png')):
    w, h = Image.open(f).size
    im = Image.new('RGB', (w, h), BG[:3]); s = min(w, h) // 3; m = mask.resize((s, s), Image.LANCZOS)
    im.paste(m, ((w - s) // 2, (h - s) // 2), m); im.save(f)
open(os.path.join(res, 'values/ic_launcher_background.xml'), 'w').write('<?xml version="1.0" encoding="utf-8"?>\n<resources>\n    <color name="ic_launcher_background">#%02X%02X%02X</color>\n</resources>\n' % BG[:3])
print('fondo', BG)

# Icônes et noms des applications d'essai : fond jaune (chauffeur) ou orange vif (admin), pour ne jamais les confondre.
def essai_res(folder, name, color):
    out = os.path.join(here, 'android/app/src', folder, 'res'); C = tuple(int(color[i:i+2], 16) for i in (1, 3, 5)) + (255,)
    def art(s):
        m = mask.resize((s, s), Image.LANCZOS); px = m.load()
        for y in range(s):
            for x in range(s):
                r, g, b, a = px[x, y]
                d = min(1.0, (abs(r - BG[0]) + abs(g - BG[1]) + abs(b - BG[2])) / 200)  # 0 = fond, 1 = dessin
                px[x, y] = tuple(int(C[i] + (BG[i] - C[i]) * d) for i in range(3)) + (a,)
        return m
    for d, s in {'mdpi': 48, 'hdpi': 72, 'xhdpi': 96, 'xxhdpi': 144, 'xxxhdpi': 192}.items():
        p = os.path.join(out, 'mipmap-' + d); os.makedirs(p, exist_ok=True)
        e = art(s); e.save(os.path.join(p, 'ic_launcher.png')); e.save(os.path.join(p, 'ic_launcher_round.png'))
        f = s * 108 // 48; fg = Image.new('RGBA', (f, f), (0, 0, 0, 0)); m = art(f * 72 // 108)
        fg.paste(m, ((f - m.width) // 2, (f - m.height) // 2)); fg.save(os.path.join(p, 'ic_launcher_foreground.png'))
    os.makedirs(os.path.join(out, 'values'), exist_ok=True)
    head = '<?xml version="1.0" encoding="utf-8"?>\n<resources>\n'
    open(os.path.join(out, 'values/ic_launcher_background.xml'), 'w').write(head + '    <color name="ic_launcher_background">%s</color>\n</resources>\n' % color)
    open(os.path.join(out, 'values/strings.xml'), 'w').write(head + '    <string name="app_name">%s</string>\n    <string name="title_activity_main">%s</string>\n</resources>\n' % (name, name))
essai_res('essai', 'DRIVER TEST', '#F2B705')
essai_res('essaiadmin', 'ADMIN TEST', '#FF6A00')
