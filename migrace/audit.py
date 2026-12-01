#!/usr/bin/env python3
"""Audit převodu: projde web jako návštěvník a vyzkouší každý odkaz a obrázek.

Použití: python3 audit.py <adresa webu, např. https://www.pension48.cz/bp> <import.json> <výstupní složka>

Kontroluje:
  - stránky ročníků /vysledky/<rok>/ a všech závodů na nich,
  - každý odkaz na stránce závodu (výsledky, propozice, registrace, mapy, fotky) a každý obrázek,
  - počty fotek a výsledků proti import.json (co mělo přijít ze starého webu),
  - staré adresy (přesměrování).
Výstup: audit.md (přehled) a audit.json (vše). Spouští se při změně tohoto souboru.
"""
import concurrent.futures as cf
import json
import os
import re
import sys
import time
import unicodedata
from urllib.parse import urljoin, urlparse

import requests
from bs4 import BeautifulSoup

UA = {'User-Agent': 'Mozilla/5.0 (audit bezecpodblanicka)'}
SOFT404 = re.compile(r'(stránka nenalezena|stranka nenalezena|page not found|nebyla nalezena|neexistuje|404 not found|not found</title>|error 404|chyba 404)', re.I)


def norm(s):
    s = unicodedata.normalize('NFKD', s or '').encode('ascii', 'ignore').decode().lower()
    return re.sub(r'[^a-z0-9]+', ' ', s).strip()


session = requests.Session()
session.headers.update(UA)


def fetch(url, tries=3):
    for i in range(tries):
        try:
            return session.get(url, timeout=60, allow_redirects=True)
        except requests.RequestException as e:
            err = str(e)
            time.sleep(3 * (i + 1))
    return err


def check(url, internal):
    """Stav jednoho odkazu: ok / chyba + popis."""
    try:
        if internal and re.search(r'\.(jpe?g|png|webp|gif|pdf|xlsx?|docx?|csv)(\?|$)', url, re.I):
            r = session.head(url, timeout=60, allow_redirects=True)
            if r.status_code in (405, 403):
                r = session.get(url, timeout=60, stream=True)
            body = ''
        else:
            r = session.get(url, timeout=45, allow_redirects=True)
            ctype = r.headers.get('content-type', '')
            body = r.text[:200000] if 'html' in ctype else ''
    except requests.RequestException as e:
        return {'ok': False, 'stav': 'nedostupné', 'detail': type(e).__name__}
    res = {'ok': r.status_code < 400, 'stav': r.status_code, 'cil': r.url if r.url != url else ''}
    if res['ok'] and body:
        title = BeautifulSoup(body, 'lxml').title
        t = title.get_text(' ', strip=True) if title else ''
        if SOFT404.search(t) or (len(body) < 3000 and SOFT404.search(body)):
            res.update(ok=False, stav='stránka „nenalezena“', detail=t[:120])
        # přesměrování z hluboké adresy na úvodní stránku = typicky smazaná stránka
        elif res['cil'] and urlparse(res['cil']).path in ('', '/') and urlparse(url).path not in ('', '/'):
            res.update(ok=False, stav='přesměrováno na úvod webu', detail=res['cil'])
    return res


def main(base, import_json, outdir):
    base = base.rstrip('/')
    host = urlparse(base).netloc
    data = json.load(open(import_json, encoding='utf-8'))
    ocekavane = {}
    for z in data['zavody']:
        ocekavane[(norm(z['nazev']), z['datum'])] = z

    # 1) Stránky ročníků → stránky závodů.
    zavody = {}
    for rok in range(2016, 2028):
        r = fetch(f'{base}/vysledky/{rok}/')
        if isinstance(r, str) or r.status_code >= 400:
            print('ročník', rok, 'nedostupný', r if isinstance(r, str) else r.status_code)
            continue
        s = BeautifulSoup(r.text, 'lxml')
        for a in s.select('main a[href*="/zavod/"], a[href*="/zavod/"]'):
            u = urljoin(r.url, a['href']).split('#')[0]
            zavody.setdefault(u, rok)
    print('stránek závodů:', len(zavody))

    # 2) Každá stránka závodu: odkazy, obrázky, počty.
    def zpracuj(u):
        r = fetch(u)
        if isinstance(r, str) or r.status_code >= 400:
            return {'url': u, 'chyba': r if isinstance(r, str) else r.status_code}
        s = BeautifulSoup(r.text, 'lxml')
        main = s.select_one('main') or s.body
        h1 = s.select_one('h1')
        nazev = re.sub(r'\s+(19|20)\d{2}$', '', h1.get_text(' ', strip=True)) if h1 else ''
        datum = ''
        m = re.search(r'/zavod/[^/]*-(\d{4})', u)
        odkazy = []
        for a in main.select('a[href]'):
            href = a['href']
            if href.startswith(('#', 'mailto:', 'tel:', 'javascript:')):
                continue
            full = urljoin(r.url, href)
            sekce = a.find_parent(id=True)
            odkazy.append({'url': full, 'text': a.get_text(' ', strip=True)[:80], 'sekce': sekce.get('id') if sekce else ''})
        obrazky = [urljoin(r.url, i.get('src')) for i in main.select('img[src]')]
        fotky = main.select('#fotky a[href], .gallery a[href], [data-by]')
        vysl = main.select('#vysledky a.file')
        text = main.get_text(' ', strip=True)
        md = re.search(r'(\d{1,2})\.\s*(\d{1,2})\.\s*(\d{4})', text)
        if md:
            datum = f'{md.group(3)}-{int(md.group(2)):02d}-{int(md.group(1)):02d}'
        return {'url': u, 'nazev': nazev, 'datum': datum, 'odkazy': odkazy, 'obrazky': obrazky,
                'fotek': len([f for f in fotky if f.has_attr('data-by')]) or len(fotky),
                'vysledku': len([v for v in vysl if '/poradi/' not in v.get('href', '')]), 'rok': m.group(1) if m else ''}

    stranky = []
    with cf.ThreadPoolExecutor(2) as ex:
        for res in ex.map(zpracuj, sorted(zavody)):
            stranky.append(res)

    # 3) Vyzkoušet všechny odkazy a obrázky (každý jednou).
    vsechny = {}
    for st in stranky:
        for o in st.get('odkazy', []):
            vsechny.setdefault(o['url'], [])
            vsechny[o['url']].append(st['url'])
        for i in st.get('obrazky', []):
            vsechny.setdefault(i, [])
            vsechny[i].append(st['url'])
    print('unikátních odkazů a obrázků:', len(vsechny))
    vysledky_kontrol = {}

    def zkus(u):
        for i in range(6):
            res = check(u, urlparse(u).netloc == host)
            if res.get('stav') != 429:
                return u, res
            time.sleep(10 * (i + 1))
        return u, res
    interni = [u for u in sorted(vsechny) if urlparse(u).netloc == host]
    obr = re.compile(r'\.(jpe?g|png|webp|gif)(\?|$)', re.I)
    # Obrázků jsou tisíce: zkouší se každý 10. (počty fotek na stránce se kontrolují zvlášť), ostatní všechno.
    interni = [u for i, u in enumerate(interni) if not obr.search(u) or i % 10 == 0]
    externi = [u for u in sorted(vsechny) if urlparse(u).netloc != host]
    with cf.ThreadPoolExecutor(2) as ex:   # hosting testovacího webu omezuje počet dotazů
        for u, res in ex.map(zkus, interni):
            vysledky_kontrol[u] = res
    with cf.ThreadPoolExecutor(8) as ex:
        for u, res in ex.map(zkus, externi):
            vysledky_kontrol[u] = res

    # Náhrada za nefunkční cizí odkazy: sport-base.cz → sport-base.eu, jinak archiv webu (Wayback Machine).
    for u, res in vysledky_kontrol.items():
        if res['ok'] or urlparse(u).netloc == host:
            continue
        if 'sport-base.cz' in u:
            alt = u.replace('sport-base.cz', 'sport-base.eu')
            a = check(alt, False)
            if a['ok']:
                res['nahrada'] = a.get('cil') or alt
                continue
        try:
            w = session.get('https://archive.org/wayback/available', params={'url': u}, timeout=60).json()
            snap = (w.get('archived_snapshots') or {}).get('closest') or {}
            if snap.get('available') and str(snap.get('status', '200')).startswith('2'):
                res['nahrada'] = snap['url']
        except Exception:
            pass

    # 4) Staré adresy (přesměrování) – vzorek z import.json.
    stare = []
    for z in data['zavody']:
        for a in (z.get('stare_adresy') or [])[:1]:
            stare.append(a)
    for r_ in data['rocniky']:
        stare += r_.get('stare_adresy', [])
    presmer = {}

    def zkus_stare(p):
        try:
            r = session.get(base + p, timeout=45, allow_redirects=True)
            return p, {'ok': r.status_code < 400 and ('/zavod/' in r.url or '/vysledky/' in r.url), 'stav': r.status_code, 'cil': r.url}
        except requests.RequestException as e:
            return p, {'ok': False, 'stav': type(e).__name__}
    with cf.ThreadPoolExecutor(2) as ex:
        for p, res in ex.map(zkus_stare, sorted(set(stare))):
            presmer[p] = res

    # 5) Porovnání s import.json.
    nesoulad = []
    for st in stranky:
        if 'chyba' in st:
            continue
        z = ocekavane.get((norm(st['nazev']), st['datum']))
        if not z:
            continue
        cek_f = len(z.get('fotky', []))
        cek_v = len(z.get('vysledky_odkazy', [])) + len(z.get('vysledky_soubory', []))
        if st['fotek'] != cek_f or st['vysledku'] < cek_v:
            nesoulad.append({'url': st['url'], 'nazev': st['nazev'], 'datum': st['datum'], 'fotek': st['fotek'], 'cekano_fotek': cek_f, 'vysledku': st['vysledku'], 'cekano_vysledku': cek_v})

    os.makedirs(outdir, exist_ok=True)
    json.dump({'stranky': stranky, 'kontroly': vysledky_kontrol, 'presmerovani': presmer, 'nesoulad': nesoulad},
              open(os.path.join(outdir, 'audit.json'), 'w', encoding='utf-8'), ensure_ascii=False, indent=1)

    # 6) Přehled.
    spatne = {u: r for u, r in vysledky_kontrol.items() if not r['ok']}
    L = ['# Audit převodu archivu', '', f'Web: {base}, stránek závodů: {len(stranky)}, vyzkoušených odkazů a obrázků: {len(vysledky_kontrol)}, nefunkčních: {len(spatne)}.', '']
    chybne_stranky = [s for s in stranky if 'chyba' in s]
    if chybne_stranky:
        L += ['## Stránky závodů, které se neotevřely', ''] + [f"- {s['url']} ({s['chyba']})" for s in chybne_stranky] + ['']
    po_domene = {}
    for u, r in spatne.items():
        d = urlparse(u).netloc
        po_domene.setdefault(d, []).append((u, r))
    L += ['## Nefunkční odkazy podle webu', '', '| Web | Počet |', '|---|---|']
    for d, lst in sorted(po_domene.items(), key=lambda kv: -len(kv[1])):
        L.append(f'| {d} | {len(lst)} |')
    L += ['', '## Nefunkční odkazy (kde jsou)', '']
    for u, r in sorted(spatne.items()):
        kde = ', '.join(sorted({urlparse(x).path.rstrip('/').split('/')[-1] for x in vsechny[u]})[:4])
        L.append(f"- `{r['stav']}` {u} {('→ ' + r.get('detail', '')) if r.get('detail') else ''} — {kde}" + (f" — náhrada: {r['nahrada']}" if r.get('nahrada') else ''))
    L += ['', '## Fotky a výsledky jinak než na starém webu', '']
    L += [f"- {n['datum']} {n['nazev']}: fotek {n['fotek']} (čekáno {n['cekano_fotek']}), výsledků {n['vysledku']} (čekáno {n['cekano_vysledku']})" for n in nesoulad] or ['- vše sedí']
    spatne_p = {p: r for p, r in presmer.items() if not r['ok']}
    L += ['', f'## Staré adresy: vyzkoušeno {len(presmer)}, nefunkčních {len(spatne_p)}', '']
    L += [f"- {p} → {r.get('stav')} {r.get('cil', '')}" for p, r in sorted(spatne_p.items())]
    open(os.path.join(outdir, 'audit.md'), 'w', encoding='utf-8').write('\n'.join(L) + '\n')
    print('\n'.join(L[:60]))


if __name__ == '__main__':
    main(sys.argv[1], sys.argv[2], sys.argv[3])
