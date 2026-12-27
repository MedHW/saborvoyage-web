#!/usr/bin/env python3
"""Comprueba el informe de un cambio. Uso: check_informe.py <archivo>... (los archivos informes/20*.md del PR)."""
import re, sys
HEADS = ["## Qué se ha hecho", "## Por qué", "## Cambios de contenido", "## Cómo se ha comprobado", "## Cómo deshacerlo", "## Pendiente"]
BAD = [
    (r"AIza[0-9A-Za-z_\-]{35}", "clave de Google"),
    (r"\b\d{8,10}:AA[0-9A-Za-z_\-]{33}\b", "token de Telegram"),
    (r"gh[pousr]_[A-Za-z0-9]{30,}|github_pat_[A-Za-z0-9_]{30,}", "token de GitHub"),
    (r"-----BEGIN [A-Z ]*PRIVATE KEY", "llave privada"),
    (r"\$2[aby]\$\d{2}\$[A-Za-z0-9./]{40,}", "huella de contraseña"),
    (r"\bSV-[A-Z0-9]{6,9}\b", "referencia de reserva"),
    (r"(?i)\b(pass(word)?|contrase[ñn]a|secret|token|api[_ ]?key|clave)\b\s*[:=]\s*\S{6,}", "una clave escrita"),
]
OK_MAIL = {"saborvoyage@gmail.com"}
errs = []
for f in sys.argv[1:]:
    t = open(f, encoding="utf-8").read()
    for h in HEADS:
        if h not in t: errs.append(f"{f}: falta el apartado «{h}»")
    if len(re.sub(r"\s+", " ", t)) < 400: errs.append(f"{f}: informe demasiado corto")
    for p, n in BAD:
        if re.search(p, t): errs.append(f"{f}: parece contener {n} (el repositorio es público)")
    for m in re.findall(r"[\w.+-]+@[\w-]+\.[\w.]+", t):
        if m.lower() not in OK_MAIL: errs.append(f"{f}: correo que no debe ir en un repositorio público")
    if re.search(r"(?<!\d)(\+?\d[\d ]{9,}\d)(?!\d)", t): errs.append(f"{f}: parece contener un teléfono")
if not sys.argv[1:]: errs.append("No hay informe: añade informes/AAAA-MM-DD-tema.md (plantilla en informes/PLANTILLA.md)")
for e in errs: print("::error::" + e)
sys.exit(1 if errs else 0)
