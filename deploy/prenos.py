#!/usr/bin/env python3
"""Přenos obsahu z testovacího webu na ostrý web (spouští workflow nasazeni-forpsi.yml).

Použití: prenos.py <adresa testovacího webu> <adresa ostrého webu> <složka pro fotky>
Token pro import se bere z proměnné BP_TOKEN. Fotky se jen stáhnou do složky,
na FTP je nahraje workflow.
"""
import json, os, sys, time, urllib.parse, urllib.request

ZDROJ, CIL, SLOZKA = (a.rstrip('/') for a in sys.argv[1:4])
TOKEN = os.environ['BP_TOKEN']
UA = {'User-Agent': 'bp-prenos/1.0'}


def get(url):
    for pokus in range(5):
        try:
            with urllib.request.urlopen(urllib.request.Request(url, headers=UA), timeout=120) as r:
                return r.read()
        except Exception as e:  # noqa: BLE001
            print(f'  znovu ({e})', flush=True)
            time.sleep(3 * (pokus + 1))
    raise SystemExit(f'Nejde stáhnout {url}')


def export(**q):
    return json.loads(get(f'{ZDROJ}/wp-json/bp/v1/prenos/export?' + urllib.parse.urlencode(q)))


def imp(body):
    data = json.dumps(body).encode()
    req = urllib.request.Request(f'{CIL}/wp-json/bp/v1/prenos/import', data=data, method='POST',
                                 headers={**UA, 'Content-Type': 'application/json', 'X-BP-Token': TOKEN})
    for pokus in range(5):
        try:
            with urllib.request.urlopen(req, timeout=300) as r:
                return json.loads(r.read())
        except urllib.error.HTTPError as e:
            raise SystemExit(f'Import odmítnut: {e.code} {e.read()[:300]!r}')
        except Exception as e:  # noqa: BLE001
            print(f'  znovu ({e})', flush=True)
            time.sleep(3 * (pokus + 1))
    raise SystemExit('Import neodpovídá')


# Skutečná adresa nového webu (s www nebo bez) a kontrola, že je to opravdu nový web.
info = json.loads(get(CIL + '/wp-json/'))
if '/bp/v1/prenos/import' not in info.get('routes', {}):
    raise SystemExit(f'{CIL} není nový web (chybí přenos), možná ještě neplatí DNS. Odpověděl: {info.get("home")}')
CIL = info['home'].rstrip('/')
print('Cíl:', CIL, flush=True)

if os.environ.get('BP_JEN_FOTKY') != 'true':
    prehled = export(co='prehled')
    puvodni = prehled['home'].rstrip('/')
    print('Zdroj:', puvodni, prehled['tabulky'])
    for t, pocet in prehled['tabulky'].items():
        od, prvni, celkem = 0, True, 0
        while od is not None:
            dav = export(co='tabulka', t=t, od=od, po=400)
            r = imp({'krok': 'tabulka', 't': t, 'prvni': prvni, 'z': puvodni, 'radky': dav['radky']})
            celkem += r['ulozeno']
            prvni, od = False, dav['dalsi']
        print(f'{t}: {celkem} z {pocet}', flush=True)

# Smazat cache a obnovit adresy hned po obsahu, ať je web vidět i před fotkami.
print('Obsah hotový:', imp({'krok': 'hotovo'}), flush=True)

soubory = export(co='soubory')
zaklad = soubory['zaklad'].rstrip('/')
print('Souborů:', len(soubory['soubory']), flush=True)


def stahni(rel):
    cil = os.path.join(SLOZKA, rel)
    if os.path.exists(cil):
        return
    os.makedirs(os.path.dirname(cil), exist_ok=True)
    data = get(zaklad + '/' + urllib.parse.quote(rel))
    with open(cil + '.part', 'wb') as f:
        f.write(data)
    os.replace(cil + '.part', cil)


from concurrent.futures import ThreadPoolExecutor
with ThreadPoolExecutor(12) as ex:
    for i, _ in enumerate(ex.map(stahni, soubory['soubory']), 1):
        if i % 1000 == 0:
            print(f'  staženo {i}', flush=True)
print('Fotky stažené.', flush=True)
