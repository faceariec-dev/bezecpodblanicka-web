// Snímky a text vybraných stránek (pro audit uspořádání obsahu).
const { chromium } = require('playwright');
const fs = require('fs');
const B = process.argv[2] || 'https://www.pension48.cz/bp/';
const OUT = process.argv[3] || 'snimky-ux';
fs.mkdirSync(OUT, { recursive: true });
(async () => {
  const b = await chromium.launch();
  const p0 = await b.newPage();
  await p0.goto(B);
  const zav = await p0.$$eval('a[href*="/zavod/"]', (as) => [...new Set(as.map((a) => a.href))]);
  const pages = { uvod: B, 'zavod-pristi': B + 'zavod/novorocni-konopiste-2027/', 'zavod-probehly': B + 'zavod/cercansky-chlum-2026/', vysledky: B + 'vysledky/2027/', poradi: B + 'poradi/2026/?hledat=novak', kontakt: B + 'kontakt/', stepanov: B + 'zavod/stepanovsky-trhak-2027/' };
  fs.writeFileSync(OUT + '/odkazy-zavodu-na-uvodu.txt', zav.join('\n'));
  for (const [n, u] of Object.entries(pages)) {
    if (!u) continue;
    for (const [d, w, h] of [['desktop', 1366, 900], ['mobil', 390, 844]]) {
      const p = await b.newPage({ viewport: { width: w, height: h }, deviceScaleFactor: 1 });
      await p.goto(u, { waitUntil: 'load', timeout: 60000 });
      await p.waitForTimeout(800);
      const errs = await p.evaluate(() => (document.body.innerText.match(/(Fatal error|Warning|Notice|Deprecated):[^\n]{0,160}/g) || []).join('\n'));
      if (errs) fs.writeFileSync(`${OUT}/${n}-CHYBA.txt`, errs);
      await p.screenshot({ path: `${OUT}/${n}-${d}.jpg`, fullPage: true, type: 'jpeg', quality: 60 });
      if (d === 'desktop') {
        const t = await p.evaluate(() => {
          const out = [];
          document.querySelectorAll('main h1, main h2, main h3, main p, main li, main a.btn, main .chip, main th').forEach((e) => { const s = e.innerText.trim().replace(/\s+/g, ' '); if (s) out.push(e.tagName + ': ' + s.slice(0, 200)); });
          return document.title + '\n' + document.documentElement.scrollHeight + ' px\n' + [...new Set(out)].join('\n');
        });
        fs.writeFileSync(`${OUT}/${n}.txt`, u + '\n' + t);
      }
      await p.close();
    }
  }
  await b.close();
})();
