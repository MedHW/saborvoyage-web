/* Recherche d'adresses hors de la base locale (hôtels, riads, villas, rues partout au Maroc).
   D'abord Google Places via places.php sur le site même, si la clé est posée sur le serveur (fichier
   ../sabor-private/config.php, hors du dépôt, jamais dans le navigateur). Sinon : Photon (OpenStreetMap), gratuit, sans clé.
   Résultat : {id,name,city,sub,type:'hotel'|'addr',lat,lng,ext:true} ; pour Google lat/lng arrivent avec Geo.resolve(). */
(()=>{
const BBOX='-17.3,21.3,-0.9,35.95';
/* Google passe par places.php sur le site même (clé hors du dépôt, voir places.php). Sans clé : OpenStreetMap. */
const GURL=()=>(window.SV_IMG||'')+'places.php';
let gOff=false;
const mode=()=>gOff?'osm':'google';
const lang=()=>{const l=window.I18N&&I18N.L||document.documentElement.lang||'fr';return /^(fr|en|es|ar|de|ru|zh|ja|ko)$/.test(l)?l:'fr'};
const cache=new Map();let ctl=null,sess='';
const HOT=['hotel','guest_house','hostel','apartment','motel','chalet','resort','camp_site'];
const tokens=q=>String(q).trim().split(/[\s,]+/).filter(Boolean);
/* «Riad Garden avenue Mohamed V villa 12» : on essaie la phrase entière, puis sans les numéros et mots de détail */
function variants(q){const t=tokens(q),v=[t.join(' ')];
  const noNum=t.filter(w=>!/\d/.test(w)&&!/^(villa|appt|appartement|apt|n°|no|num|numero|numéro|etage|étage|porte|bloc|lot|résidence|residence|imm|immeuble)$/i.test(w));
  if(noNum.length&&noNum.length<t.length)v.push(noNum.join(' '));
  const core=noNum.filter(w=>!/^(riad|ryad|hotel|hôtel|dar|villa|maison|the|le|la|les|de|du|des)$/i.test(w));
  if(core.length&&core.length<noNum.length)v.push(core.join(' '));
  if(noNum.length>3)v.push(noNum.slice(0,3).join(' '),noNum.slice(-3).join(' '));
  return [...new Set(v)].filter(x=>x.length>=3)}
function fromPhoton(f){const p=f.properties||{},c=f.geometry&&f.geometry.coordinates;if(!c||p.countrycode&&p.countrycode!=='MA'&&p.countrycode!=='EH')return null;
  if(p.osm_value==='aerodrome')return null;
  const street=[p.housenumber,p.street].filter(Boolean).join(' '),city=p.city||p.town||p.village||p.county||p.state||'Maroc';
  const name=p.name||street||p.locality||p.district||city;if(!name)return null;
  const sub=[p.name&&street,p.locality||p.district,city].filter(Boolean).filter((x,i,a)=>a.indexOf(x)===i&&x!==name).join(' · ');
  return {id:'o:'+p.osm_type+p.osm_id,name,city,sub,type:HOT.includes(p.osm_value)||p.osm_key==='tourism'?'hotel':'addr',lat:c[1],lng:c[0],ext:true}}
const nz=s=>String(s||'').normalize('NFD').replace(/[\u0300-\u036f]/g,'').toLowerCase();
const GEN=new Set('riad hotel hôtel dar villa avenue av rue bd boulevard route place quartier residence résidence maison appartement appt the le la les de du des el al and et'.split(' '));
/* une faute ou une autre orthographe passe : Marrakesh = Marrakech, Kniza = Knizza */
function ed1(a,b){if(Math.abs(a.length-b.length)>1)return false;let i=0,j=0,d=0;
  while(i<a.length&&j<b.length){if(a[i]===b[j]){i++;j++;continue}if(++d>1)return false;
    if(a.length>b.length)i++;else if(b.length>a.length)j++;else{i++;j++}}
  return d+(a.length-i)+(b.length-j)<=1}
function hit(h,hw,w){if(h.includes(w))return true;if(w.length<4)return false;
  return hw.some(x=>x.length>=4&&(ed1(x,w)||(w.length>=5&&x.slice(0,5)===w.slice(0,5))||x.startsWith(w)))}
const kmTo=(a,b)=>{const R=6371,r=Math.PI/180,x=Math.sin((b.lat-a.lat)*r/2)**2+Math.cos(a.lat*r)*Math.cos(b.lat*r)*Math.sin((b.lng-a.lng)*r/2)**2;return 2*R*Math.asin(Math.sqrt(x))};
/* OpenStreetMap répond même quand rien ne correspond : on garde ce qui contient les mots importants, et ce qui est proche */
function rank(list,q,near){const sig=tokens(nz(q)).filter(w=>w.length>=3&&!/\d/.test(w)&&!GEN.has(w));const seen=new Set();
  return list.map(l=>{const h=' '+nz(l.name+' '+l.sub+' '+l.city)+' ';const hw=h.split(/[^a-z0-9]+/).filter(Boolean);let m=0;for(const w of sig)if(hit(h,hw,w))m++;
    const d=near?kmTo(near,l):0;return {l,m,s:m*10-(near?Math.min(d,400)/20:0)+(l.type==='hotel'?1:0)}})
   .filter(x=>x.m>=Math.min(2,sig.length)).filter(x=>{const k=nz(x.l.name+'|'+x.l.sub);if(seen.has(k))return false;seen.add(k);return true})
   .sort((a,b)=>b.s-a.s).map(x=>({...x.l,score:x.m/(sig.length||1),km:near?Math.round(kmTo(near,x.l)):null}))}
async function photon(q,near,signal){let out=[];
  for(const v of variants(q)){
    const u='https://photon.komoot.io/api/?limit=12&lang=fr&bbox='+BBOX+'&q='+encodeURIComponent(v)+(near?'&lat='+near.lat+'&lon='+near.lng+'&location_bias_scale=0.6':'');
    let r=await fetch(u,{signal}).catch(e=>{if(e.name==='AbortError')throw e;return null});
    if(!r||!r.ok){await new Promise(z=>setTimeout(z,400));r=await fetch(u,{signal})}/* le serveur public répond parfois « trop de requêtes » */
    if(!r.ok)throw new Error('photon');
    out=rank(((await r.json()).features||[]).map(fromPhoton).filter(Boolean),q,near);
    if(out.length)break}
  return out.slice(0,6)}
async function google(q,near,signal){
  if(!sess)sess=(crypto.randomUUID?crypto.randomUUID():String(Math.random()).slice(2));
  /* pas de position envoyée : Google classe par pertinence sur tout le Maroc (un biais autour de l'autre bout du trajet cachait la ville d'arrivée) */
  const r=await fetch(GURL()+'?s='+encodeURIComponent(sess)+'&l='+lang()+'&q='+encodeURIComponent(q),{signal});
  if(r.status===503||r.status===404||r.status===403){const j=await r.json().catch(()=>({}));if(j.error!=='quota')gOff=true;throw new Error('off')}
  if(!r.ok)throw new Error('google');return ((await r.json()).r||[]).map(x=>({...x,ext:true,g:true}))}
async function search(q,near){
  q=String(q).trim();if(q.length<3)return [];
  const key=mode()+'|'+q.toLowerCase()+'|'+(near?near.lat.toFixed(1)+','+near.lng.toFixed(1):'');
  if(cache.has(key))return cache.get(key);
  if(ctl)ctl.abort();ctl=new AbortController();const s=ctl.signal;
  let res=[],fail=false;
  if(!gOff){try{res=await google(q,near,s)}catch(e){if(e.name==='AbortError')throw e;res=[]}}
  if(!res.length){try{res=await photon(q,near,s)}catch(e){if(e.name==='AbortError')throw e;res=[];fail=true}}
  if(!fail)cache.set(key,res);/* un échec réseau n'est pas gardé : on réessaiera à la prochaine frappe */
  return res}
/* Google ne donne la position qu'au choix du lieu (une requête « détails » qui clôt la session) */
async function resolve(l){if(!l||!l.g||l.lat!=null)return l;
  const r=await fetch(GURL()+'?s='+encodeURIComponent(sess)+'&l='+lang()+'&id='+encodeURIComponent(l.id.slice(2)));sess='';
  if(!r.ok)throw new Error('place');const d=await r.json();return {...l,lat:d.lat,lng:d.lng,city:d.city||l.city}}
window.Geo={search,resolve,mode,_rank:rank,_variants:variants};
})();
