// Kit commercial : captures de la démonstration (données fictives) puis manuel, présentation, flyer, dépliant et e-mails.
//   node kit/generer.js   (base de test comme pour les tests ; écrit dans kit/sortie)
const fs = require('fs'), path = require('path');
const { chromium } = require('playwright');
const { demarrer } = require('../tests/serveur.js');
const R = path.join(__dirname, '..'), S = path.join(__dirname, 'sortie'), C = path.join(S, 'captures');
const ADRESSE = 'https://nibras.jawladev.com/', ESSAI = 'https://jawladev.com/#nibras/essai', COURRIEL = 'nibras@jawladev.com';
const qrcode = require('../web/assets/qr.js');
const TXT = {
  fr: { dir: 'ltr', nom: 'Français', slogan: 'La gestion de votre école privée, claire comme le jour.', sous: 'Maternelle, primaire, moyen, secondaire. Sur ordinateur et téléphone, en français, arabe et anglais.',
    points: [['Élèves et classes', 'Dossiers, responsables, import depuis un tableur.'], ['Emploi du temps', 'Sans double réservation d’enseignant, de salle ou de classe.'], ['Appel', 'En quelques touches sur téléphone, avec ou sans cartes QR.'], ['Notes et bulletins', 'Vos barèmes, validation puis publication, en français, arabe ou bilingue.'], ['Frais et reçus', 'Vos tarifs, échéances, reçus numérotés sans trou, suivi des impayés.'], ['Parents', 'Absences, bulletins, paiements et annonces au même endroit.']],
    confiance: 'Chaque personne ne voit que ce que son rôle autorise ; les consultations de dossiers sont inscrites dans un journal.', essai: 'Demander une évaluation gratuite', adresse: 'Adresse de l’application', contact: 'Contact', manuel: 'Manuel d’utilisation', presentation: 'Présentation', nonInclus: 'Le paiement en ligne n’est pas proposé dans cette version.',
    objet: 'Nibras, la gestion de votre école privée', courriel: 'Madame, Monsieur,\n\nNibras réunit les élèves, l’emploi du temps, l’appel, les notes, les frais et l’espace parents de votre école dans une seule application, sur ordinateur et téléphone, en français, arabe et anglais.\n\nVoulez-vous l’essayer gratuitement ? {essai}\n\nApplication : {adresse}\nContact : {courriel}\n\nCordialement,\nJawlaDev' },
  en: { dir: 'ltr', nom: 'English', slogan: 'Run your private school with a clear view.', sous: 'Preschool to secondary. On computer and phone, in French, Arabic and English.',
    points: [['Students and classes', 'Records, guardians, import from a spreadsheet.'], ['Timetable', 'No double booking of a teacher, room or class.'], ['Roll call', 'A few taps on the phone, with or without QR cards.'], ['Grades and report cards', 'Your scales, validation then publication, in French, Arabic or bilingual.'], ['Fees and receipts', 'Your tariffs, instalments, gap-free numbered receipts, overdue follow-up.'], ['Parents', 'Absences, report cards, payments and notices in one place.']],
    confiance: 'Each person only sees what their role allows; access to student records is logged.', essai: 'Request a free evaluation', adresse: 'Application address', contact: 'Contact', manuel: 'User guide', presentation: 'Presentation', nonInclus: 'Online payment is not offered in this version.',
    objet: 'Nibras, management for your private school', courriel: 'Hello,\n\nNibras brings your school’s students, timetable, roll call, grades, fees and parent area together in one application, on computer and phone, in French, Arabic and English.\n\nWould you like to try it for free? {essai}\n\nApplication: {adresse}\nContact: {courriel}\n\nKind regards,\nJawlaDev' },
  ar: { dir: 'rtl', nom: 'العربية', slogan: 'تسيير مدرستكم الخاصة بوضوح.', sous: 'التحضيري والابتدائي والمتوسط والثانوي. على الحاسوب والهاتف، بالعربية والفرنسية والإنجليزية.',
    points: [['التلاميذ والأقسام', 'ملفات وأولياء واستيراد من جدول.'], ['استعمال الزمن', 'دون تعارض في الأستاذ أو القاعة أو القسم.'], ['المناداة', 'ببضع لمسات على الهاتف، مع بطاقات QR أو بدونها.'], ['النقاط والكشوف', 'سلالمكم، مصادقة ثم نشر، بالعربية أو الفرنسية أو باللغتين.'], ['الرسوم والوصولات', 'تعريفاتكم وأقساطكم ووصولات مرقمة دون فراغ ومتابعة المتأخرات.'], ['الأولياء', 'الغيابات والكشوف والدفعات والإعلانات في مكان واحد.']],
    confiance: 'لا يرى كل شخص إلا ما يسمح به دوره، ويُسجَّل الاطلاع على ملفات التلاميذ.', essai: 'اطلبوا تقييماً مجانياً', adresse: 'عنوان التطبيق', contact: 'للتواصل', manuel: 'دليل الاستعمال', presentation: 'عرض تقديمي', nonInclus: 'الدفع الإلكتروني غير متوفر في هذا الإصدار.',
    objet: 'نبراس لتسيير مدرستكم الخاصة', courriel: 'السلام عليكم،\n\nيجمع نبراس التلاميذ واستعمال الزمن والمناداة والنقاط والرسوم وفضاء الأولياء في تطبيق واحد، على الحاسوب والهاتف، بالعربية والفرنسية والإنجليزية.\n\nهل تودون تجربته مجاناً؟ {essai}\n\nالتطبيق: {adresse}\nللتواصل: {courriel}\n\nمع تحياتنا،\nJawlaDev' }
};
const ech = s => String(s).replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
const image = f => 'data:image/' + (f.endsWith('.png') ? 'png' : 'jpeg') + ';base64,' + fs.readFileSync(f).toString('base64');
function qr(texte) { const q = qrcode(0, 'M'); q.addData(texte); q.make(); return q.createSvgTag({ cellSize: 4, margin: 8, scalable: true }); }
const LOGO = image(path.join(R, 'web/icon-512.png'));
function page(l, corps, css = '') {
  return `<!doctype html><html lang="${l}" dir="${TXT[l].dir}"><head><meta charset="utf-8"><style>
body{font-family:Inter,'Noto Sans Arabic',system-ui,sans-serif;color:#10273f;margin:0;font-size:12px;line-height:1.45}
h1{font-size:26px;margin:0 0 6px}h2{font-size:16px;margin:14px 0 4px}p{margin:4px 0}.tete{display:flex;gap:14px;align-items:center}.tete img{width:64px;height:64px}
.points{display:grid;grid-template-columns:1fr 1fr;gap:8px}.point{border:1px solid #d5e2ee;border-radius:8px;padding:8px}.point h2{margin:0 0 2px;font-size:13px}
.qr svg{width:110px;height:110px}.bas{display:flex;justify-content:space-between;align-items:center;gap:14px;margin-top:14px;border-top:2px solid #0b6fa4;padding-top:10px}
.capture{width:100%;border:1px solid #d5e2ee;border-radius:8px}.saut{break-before:page}a{color:#0b6fa4}${css}</style></head><body>${corps}</body></html>`;
}
const tete = (l, titre) => `<div class="tete"><img src="${LOGO}" alt=""><div><h1>Nibras · نبراس</h1><p>${ech(titre || TXT[l].slogan)}</p></div></div>`;
const points = l => `<div class="points">${TXT[l].points.map(([a, b]) => `<div class="point"><h2>${ech(a)}</h2><p>${ech(b)}</p></div>`).join('')}</div>`;
const bas = l => `<div class="bas"><div><p><strong>${ech(TXT[l].essai)}</strong><br><a href="${ESSAI}" dir="ltr">${ESSAI}</a></p><p>${ech(TXT[l].adresse)} : <a href="${ADRESSE}" dir="ltr">${ADRESSE}</a></p><p>${ech(TXT[l].contact)} : <span dir="ltr">${COURRIEL}</span></p></div><div class="qr">${qr(ESSAI)}</div></div>`;

(async () => {
  fs.rmSync(S, { recursive: true, force: true }); fs.mkdirSync(C, { recursive: true });
  const s = await demarrer(8795), nav = await chromium.launch();
  // captures de la démonstration : uniquement des données fictives
  const VUES = [['accueil', 'demo', '', 1280], ['eleves', 'demo', 'eleves', 1280], ['emploi', 'demo', 'emploi', 1280], ['statistiques', 'demo', 'statistiques', 1280], ['appel', 'demo-prof', 'appel', 390], ['parent', 'demo-parent', '', 390]];
  for (const l of ['fr', 'ar']) for (const [nom, compte, route, largeur] of VUES) {
    const ctx = await nav.newContext({ viewport: { width: largeur, height: largeur > 500 ? 800 : 844 }, deviceScaleFactor: 2, locale: l === 'ar' ? 'ar-DZ' : 'fr-FR' });
    const p = await ctx.newPage(); await p.addInitScript(x => localStorage.setItem('nibras_lang', x), l);
    await p.goto(s.base + '/'); await p.selectOption('.bdp-prefs select', l);
    await p.fill('[name=code]', 'DEMO'); await p.fill('[name=identifiant]', compte); await p.fill('[name=mot_de_passe]', 'demo'); await p.click('#vue button[type=submit]');
    await p.waitForSelector('.demo');
    await p.evaluate(async r => { history.replaceState(null, '', '#/' + r); await rendre(); }, route); await p.waitForLoadState('networkidle'); await p.waitForTimeout(300);
    await p.screenshot({ path: `${C}/${nom}-${l}.jpg`, type: 'jpeg', quality: 82 }); await ctx.close();
  }
  const aide = JSON.parse(fs.readFileSync(path.join(R, 'dev/aide.json'), 'utf8')), p = await nav.newPage();
  const pdf = async (fichier, html, options = {}) => { await p.setContent(html, { waitUntil: 'load' }); await p.pdf({ path: path.join(S, fichier), format: 'A4', printBackground: true, margin: { top: '14mm', bottom: '14mm', left: '14mm', right: '14mm' }, ...options }); };
  for (const l of ['fr', 'en', 'ar']) {
    const t = TXT[l], cl = l === 'ar' ? 'ar' : 'fr', cap = (n, w = 100) => `<img class="capture" style="width:${w}%" src="${image(`${C}/${n}-${cl}.jpg`)}" alt="">`;
    await pdf(`flyer-${l}.pdf`, page(l, tete(l) + `<p>${ech(t.sous)}</p>` + cap('accueil', 90) + points(l) + bas(l), 'body{font-size:11px}'), { format: 'A4' });
    await pdf(`depliant-${l}.pdf`, page(l, `<div class="plis"><section>${tete(l)}<p>${ech(t.sous)}</p>${cap('parent', 52)}</section><section>${t.points.map(([a, b]) => `<div class="point"><h2>${ech(a)}</h2><p>${ech(b)}</p></div>`).join('')}</section><section>${cap('appel', 45)}<p>${ech(t.confiance)}</p><p>${ech(t.nonInclus)}</p><div class="qr">${qr(ESSAI)}</div><p><strong>${ech(t.essai)}</strong><br><span dir="ltr">${ADRESSE}</span><br><span dir="ltr">${COURRIEL}</span></p></section></div>`,
      '.plis{display:grid;grid-template-columns:1fr 1fr 1fr;gap:10mm}.point{margin-bottom:6px}h1{font-size:18px}.tete img{width:40px;height:40px}'), { landscape: true });
    await pdf(`presentation-${l}.pdf`, page(l, tete(l, t.presentation) + `<h2>${ech(t.slogan)}</h2><p>${ech(t.sous)}</p>` + points(l) + `<p>${ech(t.confiance)}</p><p>${ech(t.nonInclus)}</p>` +
      ['accueil', 'eleves', 'emploi', 'statistiques'].map(n => `<div class="saut">${cap(n)}</div>`).join('') + bas(l)), { landscape: true });
    await pdf(`manuel-${l}.pdf`, page(l, tete(l, t.manuel) + aide.map(a => `<h2>${ech(a[l][0])}</h2><p>${ech(a[l][1])}</p>`).join('') + bas(l)));
    fs.writeFileSync(path.join(S, `courriel-${l}.txt`), 'Objet / Subject: ' + t.objet + '\n\n' + t.courriel.replace('{essai}', ESSAI).replace('{adresse}', ADRESSE).replace('{courriel}', COURRIEL) + '\n');
  }
  await nav.close(); s.arreter();
  console.log(fs.readdirSync(S).join(' '));
})().catch(e => { console.error(e); process.exit(1); });
