/* Idiomas nuevos (de, ru, zh, ja, ko): cada texto de la web tiene traducción en los cinco, y las reglas con números funcionan.
   Sin navegador: se cargan los diccionarios con un I18N de pega.   Uso: node tests/lang.test.js */
const fs=require('fs'),path=require('path'),root=path.join(__dirname,'..');
const norm=s=>String(s).replace(/\s+/g,' ').trim();
let bad=0;const ok=(c,m)=>{if(!c){bad++;console.log('  FALLO',m)}};
/* claves francesas de los diccionarios de siempre */
const FR=new Set();
global.window={I18N:{L:'en',add:o=>Object.keys(o).forEach(k=>FR.add(norm(k))),rule(){},addAr(){},ruleAr(){}}};global.I18N=window.I18N;
for(const f of ['i18n-dict','i18n-chauf','i18n-rent','i18n-cond'])(0,eval)(fs.readFileSync(path.join(root,f+'.js'),'utf8'));
/* se quedan igual en todos los idiomas: el eslogan en inglés y la dirección */
const SAME=new Set(['Keep travel','simple','© Sabor Voyage · Keep travel simple','223 avenue Mohammed V','Résidence Nacarat','Guéliz']);
const SAMPLES=['4 jours','1 jour','Jusqu\'à 7 places','5 places','Franchise de 1 000 €','Gratuits, 2 au maximum','Facturation par tranche de 24 heures, 60 min offertes au retour.','J\'ai 23 ans ou plus et mon permis a plus de 2 ans.','La voiture se réserve au moins 24 h à l\'avance. Pour un départ plus proche, écrivez-nous sur WhatsApp.','Location de 3 jours minimum.','Location de 60 jours maximum en ligne. Écrivez-nous sur WhatsApp.','2 sièges bébé au maximum.','Plus que 3 places ce jour-là.','Il reste environ 40 % des places ce jour-là.','Certains jours dès 300 MAD : ouvrez le calendrier.','Aéroport Marrakech Ménara (RAK)','Gare de Casablanca (ONCF)','Marrakech centre-ville','De 2 à 6 personnes.','Jusqu\'à 4 personnes','12 avis · Booking.com','5 photos','Voir les 12 photos','Étape 2 sur 3','3 logements','540 MAD / nuit','dès 540 MAD / nuit','7 places','2 valises','1 siège enfant','100 km inclus','Aller simple pour 2 passagers','Aller-retour pour 1 passagers','De Marrakech à Essaouira','Environ 2 h 40','Payer 300 MAD par carte','Réserver et payer 300 MAD','90 MAD maintenant, 210 MAD au chauffeur','90 MAD maintenant, 210 MAD sur place','540 MAD × 3 nuits','400 MAD × 2 personnes','Prix pour 1 à 2 personnes','pour 1 à 2 personnes','Prix pour 1 personne','200 MAD par voyageur supplémentaire','Code appliqué : −50 MAD','Réservation en ligne possible au moins 30 min avant la prise en charge. Pour un départ plus proche, écrivez-nous sur WhatsApp.','180 km × 7,7 MAD par km, tout compris','Le chauffeur se réserve au moins 12 h à l\'avance. Le plus tôt possible : 30/12 à 09:00.','9 chiffres pour ce pays','Numéro de téléphone incomplet : 9 à 10 chiffres attendus.','Appeler +212 661 15 20 52','Téléphone : +212 524 43 81 60','Chambre 1: 1 grand lit double Salon : 2 canapés-lits'];
for(const L of ['de','ru','zh','ja','ko']){
  const D=new Map(),P=[];
  const t=s=>{const k=norm(s);if(D.has(k))return D.get(k);for(const [re,f] of P){const r=re.exec(k);if(r){const o=f(r,t);if(o)return o}}return s};
  global.window={I18N:{L,X:true,t,addX:o=>{for(const k in o)D.set(norm(k),o[k])},ruleX:(re,f)=>P.push([re,f])}};global.I18N=window.I18N;
  (0,eval)(fs.readFileSync(path.join(root,'i18n-'+L+'.js'),'utf8'));(0,eval)(fs.readFileSync(path.join(root,'i18n-x.js'),'utf8'));
  ok(D.size>700&&P.length>50,L+': diccionario y reglas cargados ('+D.size+', '+P.length+')');
  for(const k of FR)if(!SAME.has(k))ok(D.has(k)&&String(D.get(k)).trim()!=='',L+': falta «'+k.slice(0,60)+'»');
  for(const s of SAMPLES){let o;try{o=t(s)}catch(e){o=null;ok(false,L+': regla rota con «'+s+'»: '+e.message)}
    ok(o&&o!==s&&!/undefined|NaN|\[object/.test(o),L+': regla sin traducir «'+s+'» → '+o)}
  if(L!=='de')ok(!/[A-Za-zÀ-ÿ]{4,}/.test(t('De 2 à 6 personnes.')+t('Aller simple pour 2 passagers')+t('540 MAD × 3 nuits').replace('MAD','')),L+': quedan palabras en francés en las reglas');
}
console.log(bad?bad+' fallo(s)':'OK');process.exit(bad?1:0);
