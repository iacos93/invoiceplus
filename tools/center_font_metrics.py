#!/usr/bin/env python3
"""Centra le maiuscole di Epilogue nella riga.

Il font di origine dichiara ascendente 1580 e discendente 470 su 2000 unità,
con maiuscole alte 1475: il centro delle maiuscole cade quasi un decimo di em
sopra il centro della riga, e in ogni pulsante, badge e campo il testo appare
alto rispetto all'icona e ai bordi. Spostare qui ascendente e discendente
(lasciando invariata la loro somma, quindi l'interlinea) corregge tutti i
componenti insieme. Si tocca il file e non il CSS perché ascent-override in
@font-face Safari lo ignora.

Le metriche "win" restano quelle originali: servono solo al ritaglio dei glifi.

Uso, dalla radice del progetto (serve fontTools con brotli, come pyftsubset):
    python3 tools/center_font_metrics.py
Si può rilanciare: i valori sono assoluti.
"""
from pathlib import Path

from fontTools.ttLib import TTFont

FONT = Path(__file__).resolve().parent.parent / "public/assets/core/fonts/epilogue-latin.woff2"

font = TTFont(FONT, recalcTimestamp=False)
hhea, os2 = font["hhea"], font["OS/2"]

somma = hhea.ascent - hhea.descent
ascendente = (somma + os2.sCapHeight) // 2
discendente = ascendente - somma

hhea.ascent = os2.sTypoAscender = ascendente
hhea.descent = os2.sTypoDescender = discendente

font.flavor = "woff2"
font.save(FONT)
print(f"{FONT.name}: ascendente {ascendente}, discendente {discendente}")
