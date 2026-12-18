/* Conditions générales: default text, shown on #conditions and in an overlay before payment.
   The owner can replace the text in the administration (Réglages). "## " starts a section. */
(function(){
const {esc}=K;
const DEF=`## 1. Qui sommes-nous
Le site saborvoyage.com est édité par l'agence Sabor Voyage, {addr}. Téléphone : {tel1}. E-mail : {mail}.
Les présentes conditions s'appliquent à toute réservation de logement, de transfert ou d'excursion faite sur le site. En validant sa réservation, le client déclare les avoir lues et acceptées.

## 2. Réservation
La réservation se fait en ligne. Le client choisit sa prestation, indique ses coordonnées exactes et paie par carte bancaire. La réservation est confirmée quand le paiement est accepté : le client reçoit alors un bon de réservation par e-mail, avec un numéro de référence.
Le client est responsable de l'exactitude des informations données (dates, heure, adresse, numéro de vol, nombre de passagers). Une erreur de sa part ne donne pas droit à un remboursement.

## 3. Prix
Les prix affichés sont fermes, toutes taxes comprises. Pour les transferts, le prix comprend le véhicule, le chauffeur, le carburant, les péages et le stationnement. Pour les excursions, le détail de ce qui est compris figure sur la page de l'excursion. La taxe de séjour des logements, si elle est due, est payée sur place.
Tous les prix sont exprimés et encaissés en dirhams marocains (MAD). Le paiement par carte est débité en MAD et les factures sont émises en MAD. Les montants affichés dans une autre monnaie sont une conversion indicative, au taux du jour : seul le montant en MAD fait foi, et votre banque peut appliquer son propre taux et ses frais de change.
Aucun supplément n'est demandé sur place, sauf demande nouvelle du client (arrêt supplémentaire, changement de trajet, temps d'attente dépassé). Pour le chauffeur privé, chaque kilomètre au-delà du kilométrage inclus est facturé 5 MAD, à régler au chauffeur.

## 4. Paiement
Le client choisit de payer la totalité en ligne, ou un acompte de 30 % en ligne et le solde sur place, en espèces ou par carte, au plus tard au début de la prestation.
Le paiement en ligne se fait sur la page sécurisée de Payzone, avec authentification 3-D Secure par la banque du client. Les cartes Visa, Mastercard et les cartes marocaines sont acceptées. Sabor Voyage ne voit ni ne conserve aucun numéro de carte.

## 5. Annulation ou modification par le client
Transferts : modification ou annulation gratuite jusqu'à 48 heures avant l'heure de prise en charge, avec remboursement intégral. À moins de 48 heures, aucune modification n'est possible et, en cas d'annulation ou d'absence, la totalité du montant payé reste acquise à l'agence.
Excursions : annulation gratuite jusqu'à 48 heures avant le départ. Passé ce délai, ou en cas d'absence au départ, le montant payé en ligne reste acquis à l'agence.
Chauffeur privé : remboursement intégral si l'annulation est demandée plus de 5 jours avant la prise en charge. Dans les 5 jours qui précèdent la prise en charge, ou en cas d'absence, l'agence conserve la totalité du montant de la réservation.
Logements : annulation gratuite jusqu'à 7 jours avant l'arrivée. Entre 7 jours et 48 heures avant l'arrivée, l'acompte de 30 % reste acquis à l'agence. À moins de 48 heures, ou si le client ne se présente pas, le montant payé en ligne reste acquis à l'agence. Arrivée à partir de 15 h 00, départ avant 11 h 00.
Une modification de date ou d'heure est gratuite, selon les disponibilités, si elle est demandée dans les mêmes délais.
Les remboursements sont faits sur la carte utilisée pour le paiement, sous 14 jours.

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
  text().split(/\n+/).forEach(l=>{l=l.trim();if(!l)return;h+=l.startsWith('## ')?'<h2>'+esc(l.slice(3))+'</h2>':'<p>'+esc(l)+'</p>'});
  if(ids.length)h+='<h2>Mentions légales</h2><p>'+ids.map(x=>esc(x[0])+' : '+esc(x[1])).join('<br>')+'</p>';
  return h;
}
const ov=document.createElement('div');ov.className='lg-ov';ov.hidden=true;
ov.innerHTML='<section class="lg-box" role="dialog" aria-modal="true" aria-labelledby="lg-h"><header><h1 id="lg-h">Conditions générales de vente</h1><button class="lg-x" aria-label="Fermer">✕</button></header><div class="lg-txt"></div></section>';
document.body.appendChild(ov);
function close(){ov.hidden=true}
ov.addEventListener('click',e=>{if(e.target===ov||e.target.closest('.lg-x'))close()});
document.addEventListener('keydown',e=>{if(e.key==='Escape'&&!ov.hidden){close();e.stopPropagation()}},true);
document.addEventListener('click',e=>{const a=e.target.closest('[data-cgv]');if(a){e.preventDefault();ov.querySelector('.lg-txt').innerHTML=html();ov.hidden=false;ov.querySelector('.lg-box').scrollTop=0;ov.querySelector('.lg-x').focus()}});
const para=t=>t.split(/\n+/).map(x=>x.trim()).filter(Boolean).map(x=>x.startsWith('## ')?'<h2>'+esc(x.slice(3))+'</h2>':'<p>'+esc(x)+'</p>').join('');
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
  'annulation':['Annulation et remboursement',()=>NOTE()+'<h2>Si vous annulez</h2>'+para(section(5))+'<h2>Si l\'agence annule</h2>'+para(section(6))+'<h2>Comment demander un remboursement</h2><p>Écrivez à '+esc(SV.site.mail)+' ou sur WhatsApp au '+esc(SV.site.tel1)+' avec votre numéro de référence. Le remboursement est fait sur la carte utilisée pour le paiement.</p>'],
  'confidentialite':['Politique de confidentialité',()=>NOTE()+para((G()?G().priv:PRIV).replace(/\{mail\}/g,SV.site.mail||''))+(SV.site.cndp?'<p>Déclaration CNDP : '+esc(SV.site.cndp)+'</p>':'')],
  'mentions-legales':['Mentions légales',()=>{const s=SV.site,r=[['Éditeur du site',s.raison||'Sabor Voyage'],['Adresse',s.addr],['Téléphone',s.tel1],...(s.wa?[['WhatsApp',s.wa]]:[]),['E-mail',s.mail],['Registre du commerce',s.rc],['ICE',s.ice],['Licence d\'agence de tourisme et de transport',s.licence],['Déclaration CNDP',s.cndp]].filter(x=>x[1]);return '<p>'+r.map(x=>esc(x[0])+' : '+esc(x[1])).join('<br>')+'</p><h2>Paiement en ligne</h2><p>Les paiements par carte sont traités par Payzone sur sa page sécurisée, avec authentification 3-D Secure.</p>'}]
};
window.Legal={DEF,html,pages,page(V,k){const p=pages[k]||pages.conditions;V.innerHTML='<div class="wrap lg-page"><div class="crumb"><a href="/">Accueil</a> / '+esc(p[0])+'</div><h1>'+esc(p[0])+'</h1><div class="lg-txt">'+p[1]()+'</div></div>'}};
})();
