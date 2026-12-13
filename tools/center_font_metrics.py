#!/usr/bin/env python3
"""Centra le maiuscole di Epilogue nella riga, senza tagliare le discendenti.

Il font di origine dichiara ascendente 1580 e discendente 470 su 2000 unità,
con maiuscole alte 1475: il centro delle maiuscole cade quasi un decimo di em
sopra il centro della riga, e in ogni pulsante, badge e campo il testo appare
alto rispetto all'icona e ai bordi. Spostare qui ascendente e discendente
(lasciando invariata la loro somma, quindi l'interlinea) corregge tutti i
componenti insieme. Si tocca il file e non il CSS perché ascent-override in
@font-face Safari lo ignora.

Quella prima versione però teneva la somma a 2050 e centrava così tanto da
portare la discendente a 288, mentre i glifi scendono a 467 sotto la baseline:
fuori dai campi il tratto in eccesso si vede lo stesso (il testo trabocca
dalla riga senza essere ritagliato), ma WebKit/Safari ritaglia il testo di un
input all'altezza dichiarata dal font, e le discendenti — g, j, p, q, y —
uscivano tagliate piatte. Il CSS non può rimediare: con line-height 1,5 il
ritaglio resta sul piano della discendente, come si vede nella ricerca globale.

La regola qui sotto tiene il centro delle maiuscole dov'era (ascendente meno
discendente fa sempre sCapHeight, quindi a parità di line-height la baseline
non si sposta di un'unità) e fa crescere il totale finché ascendente e
discendente coprono i glifi estremi, più un margine di un cinquantesimo di em
perché il piano di ritaglio non tocchi il tratto. L'interlinea «normal» sale
da 2050 a circa 2490: in pratica conta solo per gli elementi che la usano
davvero (i campi di una riga), dove è giusto che la riga sia alta quanto il
font, discendenti comprese.

Le metriche "win" restano quelle originali: servono solo al ritaglio dei glifi.

Uso, dalla radice del progetto (serve fontTools con brotli, come pyftsubset):
    python3 tools/center_font_metrics.py
Si può rilanciare: i valori sono assoluti e i limiti dei glifi non cambiano.
"""
from pathlib import Path

from fontTools.ttLib import TTFont

FONT = Path(__file__).resolve().parent.parent / "public/assets/core/fonts/epilogue-latin.woff2"

font = TTFont(FONT, recalcTimestamp=False)
hhea, os2, glyf = font["hhea"], font["OS/2"], font["glyf"]

# Limiti estremi dei glifi già presenti nel sottoinsieme servito. Si passa
# dall'ordine dei glifi: glyf[name] decompila il glifo, e solo allora yMin/yMax
# esistono (i glifi vuoti, come lo spazio, non li hanno e non contano).
limiti = [glyf[n] for n in font.getGlyphOrder() if hasattr(glyf[n], "yMin")]
sotto = min(g.yMin for g in limiti)
sopra = max(g.yMax for g in limiti)
margine = font["head"].unitsPerEm // 50

# Centro delle maiuscole sulla mezzeria della riga: ascendente - |discendente|
# deve valere sCapHeight. Cresce chi dei due lati ha bisogno di più spazio.
ascendente = max(sopra, -sotto + os2.sCapHeight) + margine
discendente = os2.sCapHeight - ascendente

hhea.ascent = os2.sTypoAscender = ascendente
hhea.descent = os2.sTypoDescender = discendente

font.flavor = "woff2"
font.save(FONT)
print(f"{FONT.name}: ascendente {ascendente}, discendente {discendente} "
      f"(glifi da {sotto} a {sopra}, margine {margine})")
