/* Conditions générales: default text, shown on #conditions and in an overlay before payment.
   The owner can replace the text in the administration (Réglages). "## " starts a section. */
(function(){
const {esc}=K;
const DEF=`## 1. Qui sommes-nous
Le site saborvoyage.com est édité par l'agence Sabor Voyage, {addr}. Téléphone : {tel1}. E-mail : {mail}.
Les présentes conditions s'appliquent à toute réservation de logement, de transfert, d'excursion ou de location de voiture faite sur le site. En validant sa réservation, le client déclare les avoir lues et acceptées.

## 2. Réservation
La réservation se fait en ligne. Le client choisit sa prestation, indique ses coordonnées exactes et paie par carte bancaire. La réservation est confirmée quand le paiement est accepté : le client reçoit alors un bon de réservation par e-mail, avec un numéro de référence.
Le client est responsable de l'exactitude des informations données (dates, heure, adresse, numéro de vol, nombre de passagers). Une erreur de sa part ne donne pas droit à un remboursement.

## 3. Prix
Les prix affichés sont fermes, toutes taxes comprises. Pour les transferts, le prix comprend le véhicule, le chauffeur, le carburant, les péages et le stationnement. Pour les excursions, le détail de ce qui est compris figure sur la page de l'excursion. La taxe de séjour des logements, si elle est due, est payée sur place.
Tous les prix sont exprimés et encaissés en dirhams marocains (MAD). Le paiement par carte est débité en MAD et les factures sont émises en MAD. Les montants affichés dans une autre monnaie sont une conversion indicative, au taux du jour : seul le montant en MAD fait foi, et votre banque peut appliquer son propre taux et ses frais de change.
Aucun supplément n'est demandé sur place, sauf demande nouvelle du client (arrêt supplémentaire, changement de trajet, temps d'attente dépassé). Pour le chauffeur privé, chaque kilomètre au-delà du kilométrage inclus est facturé 5 MAD, à régler au chauffeur.
Pour la location de voitures, le prix s'entend par tranche de 24 heures et comprend le kilométrage illimité, l'assurance tous risques, la livraison et la reprise à l'aéroport. En cas de dommage, la franchise indiquée à la réservation reste à la charge du client.

## 4. Paiement
Le client choisit de payer la totalité en ligne, ou un acompte de 30 % en ligne et le solde sur place, en espèces ou par carte, au plus tard au début de la prestation.
Le paiement en ligne se fait sur la page sécurisée de Payzone, avec authentification 3-D Secure par la banque du client. Les cartes Visa, Mastercard et les cartes marocaines sont acceptées. Sabor Voyage ne voit ni ne conserve aucun numéro de carte.

## 5. Modification et annulation par le client
Le lien « Gérer ma réservation » de l'e-mail de confirmation permet de changer la date, l'heure ou les coordonnées, ou d'annuler, dans les délais ci-dessous. Chaque demande reçoit un numéro (M1, M2…) et une réponse par e-mail.
### Transferts
Modification : à plus de 48 heures de la prise en charge, le changement est appliqué tout de suite. Entre 48 et 12 heures, la demande est transmise à l'équipe, qui fait son possible pour l'accepter sans pouvoir le garantir. À moins de 12 heures, écrivez-nous sur WhatsApp. Pour un aller-retour, le délai se compte pour chaque trajet.
Annulation : remboursement intégral jusqu'à 48 heures avant la prise en charge. Après, ou en cas d'absence, le montant payé reste acquis à l'agence.
### Logements
Modification : jusqu'à 14 jours avant l'arrivée, selon les disponibilités et après confirmation de l'équipe.
Annulation : remboursement intégral jusqu'à 14 jours avant l'arrivée. Ensuite, quel que soit le montant payé, il reste acquis à l'agence.
Arrivée à partir de 15 h 00, départ avant 11 h 00.
### Excursions
Modification ou annulation jusqu'à 72 heures avant le départ, avec remboursement intégral ; les changements sont confirmés par l'équipe. Passé ce délai, ou en cas d'absence, le montant payé reste acquis à l'agence.
### Chauffeur privé
Modification ou annulation avec remboursement intégral si elles sont demandées plus de 5 jours avant la prise en charge. Après, ou en cas d'absence, l'agence conserve le montant déjà payé.
### Location de voitures
Modification ou annulation avec remboursement intégral si elles sont demandées plus de 5 jours avant la prise en charge. Après, ou en cas d'absence, l'agence conserve le montant déjà payé.
### Remboursement
Les remboursements sont faits sur la carte utilisée pour le paiement, sous 14 jours. Si une modification est refusée, la réservation reste valable telle qu'elle était.

## 6. Annulation par l'agence
Si Sabor Voyage doit annuler une prestation (panne, météo dangereuse, route fermée, logement indisponible), le client choisit entre une solution équivalente et le remboursement intégral des sommes payées.

## 7. Transferts : attente et retards
À l'aéroport, le chauffeur suit le vol et attend le client avec une pancarte à son nom, sans supplément, jusqu'à 60 minutes après l'atterrissage. Ailleurs, l'attente gratuite est de 15 minutes. Au-delà, le chauffeur peut repartir et la course est due.
Si le vol est retardé ou annulé, le client prévient l'agence dès que possible : le transfert est décalé sans frais, selon les disponibilités.
Le nombre de passagers et de bagages ne peut pas dépasser la capacité du véhicule réservé. Un siège enfant est fourni gratuitement s'il est demandé à la réservation.

## 8. Logements
L'arrivée se fait à partir de 15 h 00 et le départ avant 11 h 00. Le client indique son heure d'arrivée à la réservation ; elle figure sur le bon. Les nuits sont comptées de l'arrivée au départ : un séjour peut commencer le jour où un autre s'achève, la nuit entre deux réservations reste disponible. Le logement est prévu pour le nombre de personnes réservé. Le client en prend soin et répond des dégâts qu'il cause. Les fêtes et les nuisances pour le voisinage sont interdites.

## 9. Excursions
Les horaires sont donnés à titre indicatif et peuvent varier selon la route et la météo. Le client signale à la réservation tout problème de santé ou de mobilité. Le guide peut modifier le programme pour des raisons de sécurité.

## 10. Responsabilité
Sabor Voyage est responsable de la bonne exécution des prestations vendues sur le site. Sa responsabilité ne peut pas être engagée en cas de force majeure, de fait d'un tiers étranger à la prestation, ou de faute du client. Les objets oubliés dans un véhicule ou un logement sont restitués s'ils sont retrouvés, aux frais du client.
Le client doit disposer des documents de voyage nécessaires (passeport, visa) et d'une assurance voyage adaptée.

## 11. Droit de rétractation
Conformément à la loi n° 31-08 sur la protection du consommateur, les prestations d'hébergement, de transport et de loisirs fournies à une date déterminée ne donnent pas lieu au délai de rétractation prévu pour la vente à distance. Les conditions d'annulation de l'article 5 s'appliquent.

## 12. Données personnelles
Les données demandées (nom, téléphone, e-mail, vol, adresse de prise en charge) servent uniquement à exécuter la réservation et à contacter le client. Elles ne sont ni vendues ni cédées. Conformément à la loi n° 09-08, le client peut demander à consulter, corriger ou supprimer ses données en écrivant à {mail}.

## 13. Réclamations et droit applicable
Toute réclamation est adressée à {mail} dans les 30 jours qui suivent la prestation. L'agence répond sous 15 jours. Les présentes conditions sont soumises au droit marocain. À défaut d'accord amiable, les tribunaux de Marrakech sont compétents.`;
const G=()=>window.I18N&&I18N.legal;
const NOTE=()=>G()?'<p class="note">'+esc(G().note)+'</p>':'';
function text(){const s=SV.site,t=(s.cgv&&s.cgv.trim())?s.cgv:(G()?G().def:DEF);return t.replace(/\{(addr|tel1|mail)\}/g,(m,k)=>s[k]||'')}
function html(){
  const s=SV.site;
  const ids=[['Raison sociale',s.raison],['Registre du commerce',s.rc],['ICE',s.ice],['Licence d\'agence de tourisme et de transport',s.licence]].filter(x=>x[1]);
  let h=NOTE();
  text().split(/\n+/).forEach(l=>{l=l.trim();if(!l)return;h+=l.startsWith('### ')?'<h3>'+esc(l.slice(4))+'</h3>':l.startsWith('## ')?'<h2>'+esc(l.slice(3))+'</h2>':'<p>'+esc(l)+'</p>'});
  if(ids.length)h+='<h2>Mentions légales</h2><p>'+ids.map(x=>esc(x[0])+' : '+esc(x[1])).join('<br>')+'</p>';
  return h;
}
const ov=document.createElement('div');ov.className='lg-ov';ov.hidden=true;
ov.innerHTML='<section class="lg-box" role="dialog" aria-modal="true" aria-labelledby="lg-h"><header><h1 id="lg-h">Conditions générales de vente</h1><button class="lg-x" aria-label="Fermer">✕</button></header><div class="lg-txt"></div></section>';
document.body.appendChild(ov);
function close(){ov.hidden=true}
ov.addEventListener('click',e=>{if(e.target===ov||e.target.closest('.lg-x'))close()});
document.addEventListener('keydown',e=>{if(e.key==='Escape'&&!ov.hidden){close();e.stopPropagation()}},true);
/* conditions de location de voitures : lues sur le serveur, où elles vivent avec le contrat (admin/src/rent_terms.php) */
function rentTerms(box){
  box.innerHTML='<p role="status">Un instant…</p>';
  const api=window.SV_API||'https://admin.saborvoyage.com';
  fetch(api+'/api/rent/terms?l='+(window.I18N?I18N.L:'fr'),{credentials:'omit'}).then(r=>r.ok?r.json():Promise.reject()).then(d=>{
    box.innerHTML='<div class="notranslate" lang="'+esc(d.lang)+'" dir="'+(d.lang==='ar'?'rtl':'ltr')+'">'+(d.note?'<p class="lg-note">'+esc(d.note)+'</p>':'')+d.a.map((x,i)=>'<h2>'+(i+1)+'. '+esc(x[0])+'</h2>'+x[1].map(p=>'<p>'+esc(p)+'</p>').join('')).join('')+'</div>'})
   .catch(()=>{box.innerHTML='<p>Conditions momentanément indisponibles. Réessayez dans un instant.</p>'})}
document.addEventListener('click',e=>{const a=e.target.closest('[data-cgv],[data-crent]');if(a){e.preventDefault();const r=a.dataset.crent!=null,tx=ov.querySelector('.lg-txt');ov.querySelector('#lg-h').textContent=r?'Conditions de location de voitures':'Conditions générales de vente';if(r)rentTerms(tx);else tx.innerHTML=html();ov.hidden=false;ov.querySelector('.lg-box').scrollTop=0;ov.querySelector('.lg-x').focus()}});
const para=t=>t.split(/\n+/).map(x=>x.trim()).filter(Boolean).map(x=>x.startsWith('### ')?'<h3>'+esc(x.slice(4))+'</h3>':x.startsWith('## ')?'<h2>'+esc(x.slice(3))+'</h2>':'<p>'+esc(x)+'</p>').join('');
function section(n){const m=new RegExp('## '+n+'\\. [^\\n]*\\n([\\s\\S]*?)(?=\\n## |$)').exec(text());return m?m[1]:''}
const PRIV=`## Quelles données nous recueillons
Pour une réservation : nom, prénom, téléphone, e-mail, dates, adresse de prise en charge et numéro de vol. Nous ne recevons jamais votre numéro de carte : il est saisi sur la page sécurisée de Payzone.
## Pourquoi
Uniquement pour exécuter votre réservation, vous envoyer le bon de réservation, vous joindre le jour de la prestation et tenir notre comptabilité.
## Qui y a accès
L'équipe de Sabor Voyage, le chauffeur ou le guide chargé de votre prestation, et notre prestataire de paiement pour le montant payé. Vos données ne sont ni vendues ni cédées à des tiers pour de la publicité.
## Combien de temps
Les données de réservation sont conservées pendant la durée exigée par la loi pour les pièces comptables, puis supprimées.
## Vos droits
Conformément à la loi n° 09-08 relative à la protection des personnes physiques à l'égard du traitement des données à caractère personnel, vous pouvez consulter, corriger ou faire supprimer vos données en écrivant à {mail}.
## Mesure d'audience
Pour améliorer le site, nous comptons de façon anonyme les pages vues, le temps passé, les étapes de réservation atteintes et les erreurs rencontrées. Aucun nom, e-mail, téléphone ni adresse saisie n'est enregistré, l'adresse IP n'est pas conservée et aucun cookie n'est déposé : l'identifiant de visite est aléatoire et disparaît à la fermeture de l'onglet. Ces données sont gardées 13 mois au maximum et ne sont jamais partagées. L'option « Ne pas suivre » de votre navigateur est respectée ; pour ne pas être compté, vous pouvez aussi nous écrire à {mail}.
## Cookies
Le site n'utilise aucun cookie publicitaire ni de suivi. Seuls les éléments nécessaires au fonctionnement du site et à la réservation sont utilisés.`;
const pages={
  'conditions':['Conditions générales de vente',()=>html()],
  'annulation':['Annulation et remboursement',()=>NOTE()+'<h2>Si vous annulez</h2>'+para(section(5))+'<h2>Si l\'agence annule</h2>'+para(section(6))+'<h2>Comment demander un remboursement</h2><p>Annulez avec votre lien : le remboursement part sur la carte utilisée pour le paiement, sous 14 jours. Une question ? Écrivez à '+esc(SV.site.mail)+' avec votre numéro de réservation.</p><p><a class="btn" href="/gerer">Recevoir mon lien</a></p>'],
  'confidentialite':['Politique de confidentialité',()=>NOTE()+para((G()?G().priv:PRIV).replace(/\{mail\}/g,SV.site.mail||''))+(SV.site.cndp?'<p>Déclaration CNDP : '+esc(SV.site.cndp)+'</p>':'')],
  'mentions-legales':['Mentions légales',()=>{const s=SV.site,r=[['Éditeur du site',s.raison||'Sabor Voyage'],['Adresse',s.addr],['Téléphone',s.tel1],...(s.wa?[['WhatsApp',s.wa]]:[]),['E-mail',s.mail],['Registre du commerce',s.rc],['ICE',s.ice],['Licence d\'agence de tourisme et de transport',s.licence],['Déclaration CNDP',s.cndp]].filter(x=>x[1]);return '<p>'+r.map(x=>esc(x[0])+' : '+esc(x[1])).join('<br>')+'</p><h2>Paiement en ligne</h2><p>Les paiements par carte sont traités par Payzone sur sa page sécurisée, avec authentification 3-D Secure.</p>'}]
};
const PAY=['Paiement','En totalité en ligne, ou 30 % d\'acompte et le solde sur place.'];
const REF=['Remboursement','Sur la carte utilisée, sous 14 jours.'];
const CD={
 transfert:['Transferts',[
  ['Prix','Prix fixe, tout compris : véhicule, chauffeur, carburant et péages.'],PAY,
  ['Modification','Au-delà de 48 h : appliquée tout de suite. De 48 h à 12 h : demande confirmée par l\'équipe, sans garantie. Moins de 12 h : par WhatsApp.'],
  ['Annulation','Remboursement intégral jusqu\'à 48 h avant la prise en charge. Après, le montant payé reste acquis.'],
  ['Attente','Aéroport : 60 minutes après l\'atterrissage, sans supplément. Ailleurs : 15 minutes.'],
  ['Vol retardé','Prévenez-nous : le transfert est décalé sans frais, selon les disponibilités.'],
  ['Bagages','Dans la limite du véhicule réservé. Siège enfant gratuit sur demande.'],REF]],
 logement:['Logements',[
  ['Arrivée et départ','Arrivée dès 15 h, départ avant 11 h. Indiquez votre heure d\'arrivée à la réservation.'],PAY,
  ['Modification','Jusqu\'à 14 jours avant l\'arrivée, selon les disponibilités, après confirmation de l\'équipe.'],
  ['Annulation','Remboursement intégral jusqu\'à 14 jours avant l\'arrivée. Ensuite, le montant payé reste acquis à l\'agence.'],
  ['Occupation','Le logement est prévu pour le nombre de personnes réservé.'],
  ['Taxe de séjour','Si elle est due, elle se règle sur place.'],REF]],
 excursion:['Excursions',[
  ['Prix','Prix par personne. Ce qui est compris figure sur la page de l\'excursion.'],PAY,
  ['Prise en charge','À votre hôtel pour les excursions. Les horaires sont indicatifs.'],
  ['Modification et annulation','Jusqu\'à 72 h avant le départ, avec remboursement intégral. Après, ou en cas d\'absence, le montant payé reste acquis.'],
  ['Santé','Signalez à la réservation tout problème de santé ou de mobilité.'],
  ['Programme','Le guide peut l\'adapter pour votre sécurité : météo, route.'],REF]],
 chauffeur:['Chauffeur privé',[
  ['Prix','Forfait selon la durée et le kilométrage inclus. Chaque kilomètre en plus : 5 MAD, à régler au chauffeur.'],PAY,
  ['Modification et annulation','Remboursement intégral si elles sont demandées plus de 5 jours avant la prise en charge. Après, le montant est conservé.'],
  ['Prise en charge','Le chauffeur vous retrouve à l\'heure et au point choisis.'],REF]],
 location:['Location de voitures',[
  ['Prix','Par tranche de 24 heures, pour une catégorie « ou similaire ». Kilométrage illimité, livraison et reprise à l\'aéroport comprises.'],PAY,
  ['Conducteur','L\'âge minimum et l\'ancienneté du permis sont indiqués à la réservation.'],
  ['Documents','Originaux du permis et du passeport ou de la carte d\'identité.'],
  ['Assurance','Tous risques. La franchise, indiquée à la réservation, reste à votre charge en cas de dommage.'],
  ['Modification et annulation','Remboursement intégral si elles sont demandées plus de 5 jours avant la prise en charge. Après, le montant est conservé.'],
  ['Retour','À l\'aéroport et à l\'heure choisis. Au-delà du délai de courtoisie, une tranche de 24 heures est ajoutée.'],
  ['Carburant','Rendu au même niveau qu\'au départ.'],REF]]
};
function cond(k){const c=CD[k];
  if(k==='location')setTimeout(()=>{const b=document.getElementById('rent-terms');if(b)rentTerms(b)},0);
  return '<dl class="cd">'+c[1].map(r=>'<div><dt>'+esc(r[0])+'</dt><dd>'+esc(r[1])+'</dd></div>').join('')+'</dl>'+(k==='location'?'<h2>Conditions complètes</h2><div id="rent-terms"></div>':'')
   +'<p class="cd-more">'+Object.keys(CD).filter(x=>x!==k).map(x=>'<a href="/conditions/'+x+'">'+esc(CD[x][0])+'</a>').join('')+'<a href="/gerer">Gérer ma réservation</a><a href="/conditions">Conditions générales complètes</a></p>'}
Object.keys(CD).forEach(k=>{pages['conditions/'+k]=['Conditions · '+CD[k][0],()=>cond(k)]});
window.Legal={DEF,html,pages,page(V,k){const p=pages[k]||pages.conditions;V.innerHTML='<div class="wrap lg-page"><div class="crumb"><a href="/">Accueil</a> / '+esc(p[0])+'</div><h1>'+esc(p[0])+'</h1><div class="lg-txt">'+p[1]()+'</div></div>'}};
})();
