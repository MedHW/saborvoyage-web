/* Places database for transfers and the search that reads it.
   Row: [id, name, city, type, lat, lng, extra search words]. Types: air, rail, port, zone, hotel, site, sabor. */
(function(){
const R=[
/* Marrakech */
['rak','Aéroport Marrakech-Menara (RAK)','Marrakech','air',31.6069,-8.0363,'airport menara'],
['mk-centre','Marrakech centre-ville','Marrakech','zone',31.6295,-7.9811,'centre ville medina gueliz downtown'],
['mk-gare','Gare de Marrakech (ONCF)','Marrakech','rail',31.6308,-8.0166,'train station'],
['mk-ctm','Gare routière CTM / Supratours','Marrakech','rail',31.6290,-8.0190,'bus autocar'],
['mk-jemaa','Place Jemaa el-Fna, Médina','Marrakech','zone',31.6258,-7.9891,'jamaa fna medina riad centre souk koutoubia'],
['mk-medina-n','Médina nord, Bab Doukkala','Marrakech','zone',31.6335,-7.9965,'riad medina'],
['mk-kasbah','Kasbah et Mellah, Médina sud','Marrakech','zone',31.6170,-7.9860,'riad bahia badi saadiens'],
['mk-gueliz','Guéliz, centre-ville','Marrakech','zone',31.6346,-8.0103,'gueliz mohammed v carre eden plaza'],
['mk-hivernage','Hivernage','Marrakech','zone',31.6225,-8.0105,'casino'],
['mk-majorelle','Jardin Majorelle','Marrakech','zone',31.6417,-8.0033,'ysl musee'],
['mk-palmeraie','La Palmeraie','Marrakech','zone',31.6700,-7.9600,'palmeraie circuit'],
['mk-agdal','Agdal, avenue Mohammed VI','Marrakech','zone',31.5960,-7.9900,'zone touristique m avenue'],
['mk-targa','Targa','Marrakech','zone',31.6500,-8.0600,''],
['mk-ourika-rd','Route de l\'Ourika','Marrakech','zone',31.5500,-7.9500,'km'],
['mk-amelkis','Amelkis, route de Ouarzazate','Marrakech','zone',31.6100,-7.9300,'golf'],
['mk-mamounia','La Mamounia','Marrakech','hotel',31.6209,-7.9972,''],
['mk-royalmansour','Royal Mansour','Marrakech','hotel',31.6265,-7.9985,''],
['mk-essaadi','Es Saadi Resort','Marrakech','hotel',31.6190,-8.0090,'saadi'],
['mk-sofitel','Sofitel Marrakech','Marrakech','hotel',31.6205,-8.0075,''],
['mk-fourseasons','Four Seasons Resort','Marrakech','hotel',31.6090,-8.0170,''],
['mk-movenpick','Mövenpick Mansour Eddahbi','Marrakech','hotel',31.6130,-8.0125,'palais des congres'],
['mk-savoy','Savoy Le Grand Hôtel','Marrakech','hotel',31.6150,-8.0130,''],
['mk-kenzimenara','Kenzi Menara Palace','Marrakech','hotel',31.5910,-8.0130,''],
['mk-kenzirose','Kenzi Rose Garden','Marrakech','hotel',31.6215,-8.0050,''],
['mk-atlasmedina','Barceló Palmeraie','Marrakech','hotel',31.6750,-7.9800,''],
['mk-mandarin','Mandarin Oriental','Marrakech','hotel',31.5950,-7.9500,''],
['mk-fairmont','Fairmont Royal Palm','Marrakech','hotel',31.5300,-8.0300,'route amizmiz'],
['mk-riutikida','Riu Tikida Garden','Marrakech','hotel',31.6600,-7.9800,''],
['mk-iberostar','Iberostar Club Palmeraie','Marrakech','hotel',31.6850,-7.9500,''],
['mk-clubmed','Club Med Marrakech La Palmeraie','Marrakech','hotel',31.6800,-7.9650,''],
['mk-aquamirage','Aqua Mirage Club','Marrakech','hotel',31.5300,-8.1000,''],
['mk-radisson','Radisson Blu Carré Eden','Marrakech','hotel',31.6340,-8.0100,'gueliz'],
['mk-selman','Selman Marrakech','Marrakech','hotel',31.5800,-8.0100,''],
['sv-majorelle','Sabor Anas Majorelle','Marrakech','sabor',31.6417,-8.0033,'appartement'],
['sv-coralia','Coralia, avenue Mohammed VI','Marrakech','sabor',31.6050,-8.0050,'appartement'],
['sv-luxury','Luxury Golf Aparts','Marrakech','sabor',31.6000,-7.9350,'appartement'],
['sv-targa','Villa Targa et Cycas Family','Marrakech','sabor',31.6500,-8.0600,'appartement'],
/* around Marrakech */
['agafay','Désert d\'Agafay, campements','Agafay','site',31.4400,-8.2000,'bivouac camp'],
['ourika','Setti Fatma, vallée de l\'Ourika','Ourika','site',31.2257,-7.6756,''],
['imlil','Imlil, Toubkal','Imlil','site',31.1370,-7.9197,'atlas'],
['oukaimeden','Oukaïmeden','Oukaïmeden','site',31.2030,-7.8610,'ski'],
['takerkoust','Lac Lalla Takerkoust','Lalla Takerkoust','site',31.3600,-8.1300,''],
['ouzoud','Cascades d\'Ouzoud','Ouzoud','site',32.0153,-6.7194,''],
/* Casablanca */
['cmn','Aéroport Casablanca Mohammed V (CMN)','Casablanca','air',33.3675,-7.5898,'airport'],
['ca-voyageurs','Gare Casa-Voyageurs','Casablanca','rail',33.5903,-7.5917,'train tgv al boraq'],
['ca-port','Gare Casa-Port','Casablanca','rail',33.6000,-7.6130,'train'],
['ca-centre','Casablanca centre, Maârif','Casablanca','zone',33.5850,-7.6330,'maarif twin center'],
['ca-anfa','Anfa et Corniche Aïn Diab','Casablanca','zone',33.5950,-7.6700,'corniche'],
['ca-hassan2','Mosquée Hassan II','Casablanca','zone',33.6085,-7.6325,''],
/* Agadir */
['aga','Aéroport Agadir Al Massira (AGA)','Agadir','air',30.3250,-9.4131,'airport'],
['ag-centre','Agadir centre et front de mer','Agadir','zone',30.4202,-9.5982,'plage corniche marina'],
['ag-founty','Founty, zone hôtelière','Agadir','zone',30.3950,-9.6000,'hotels'],
['taghazout','Taghazout Bay','Taghazout','zone',30.5426,-9.7112,'surf'],
/* Essaouira */
['esu','Aéroport Essaouira-Mogador (ESU)','Essaouira','air',31.3975,-9.6817,'airport'],
['es-medina','Essaouira, médina et port','Essaouira','zone',31.5125,-9.7700,'bab marrakech'],
['es-plage','Essaouira, plage et Diabat','Essaouira','zone',31.4950,-9.7600,'sofitel golf mogador'],
/* Fès, Meknès */
['fez','Aéroport Fès-Saïs (FEZ)','Fès','air',33.9273,-4.9780,'airport fes'],
['fe-medina','Fès el-Bali, Bab Boujloud','Fès','zone',34.0626,-4.9832,'medina riad fes'],
['fe-gare','Gare de Fès','Fès','rail',34.0470,-4.9990,'train fes'],
['fe-ville','Fès ville nouvelle','Fès','zone',34.0370,-5.0000,'fes'],
['meknes','Meknès centre','Meknès','zone',33.8935,-5.5473,'meknes'],
/* Rabat */
['rba','Aéroport Rabat-Salé (RBA)','Rabat','air',34.0515,-6.7515,'airport'],
['ra-agdal','Gare Rabat-Agdal','Rabat','rail',33.9980,-6.8560,'train tgv'],
['ra-centre','Rabat centre, Hassan','Rabat','zone',34.0209,-6.8416,'medina oudayas'],
/* Tanger, Nord */
['tng','Aéroport Tanger Ibn Battouta (TNG)','Tanger','air',35.7269,-5.9169,'airport'],
['ta-gare','Gare Tanger-Ville','Tanger','rail',35.7720,-5.7860,'train tgv al boraq'],
['ta-centre','Tanger centre et médina','Tanger','zone',35.7850,-5.8130,'kasbah corniche'],
['ta-med','Port Tanger Med','Tanger','port',35.8800,-5.5000,'ferry bateau'],
['ta-port','Port Tanger Ville','Tanger','port',35.7890,-5.8050,'ferry tarifa'],
['tetouan','Tétouan centre','Tétouan','zone',35.5785,-5.3684,'tetouan'],
['chefchaouen','Chefchaouen, médina','Chefchaouen','zone',35.1688,-5.2636,'chaouen ville bleue'],
['sv-dar','Dar El Cadi, Kaâ Asras','Kaâ Asras','sabor',35.4200,-4.9800,'kaa asras oued laou'],
/* Sud */
['oz','Aéroport Ouarzazate (OZZ)','Ouarzazate','air',30.9391,-6.9094,'airport'],
['oz-centre','Ouarzazate centre','Ouarzazate','zone',30.9189,-6.8934,'studios kasbah taourirt'],
['aitben','Aït-Ben-Haddou','Aït-Ben-Haddou','site',31.0470,-7.1319,'ait ben haddou ksar'],
['dades','Gorges du Dadès, Boumalne','Dadès','site',31.3700,-5.9800,'dades'],
['todra','Gorges du Todra, Tinghir','Tinghir','site',31.5140,-5.5320,'todgha'],
['merzouga','Merzouga, dunes de l\'Erg Chebbi','Merzouga','site',31.0802,-4.0134,'sahara desert'],
['zagora','Zagora','Zagora','zone',30.3300,-5.8380,'draa'],
['mhamid','M\'Hamid El Ghizlane','M\'Hamid','site',29.8250,-5.7200,'chegaga sahara'],
/* autres aéroports */
['ndr','Aéroport Nador-Al Aroui (NDR)','Nador','air',34.9888,-3.0282,'airport'],
['oud','Aéroport Oujda-Angads (OUD)','Oujda','air',34.7872,-1.9240,'airport'],
['ahu','Aéroport Al Hoceima-Cherif Al Idrissi (AHU)','Al Hoceima','air',35.1771,-3.8395,'airport'],
['ttu','Aéroport Tétouan-Sania Ramel (TTU)','Tétouan','air',35.5943,-5.3200,'airport tetouan'],
['erh','Aéroport Errachidia-Moulay Ali Chérif (ERH)','Errachidia','air',31.9475,-4.3983,'airport merzouga'],
['ozg','Aéroport Zagora (OZG)','Zagora','air',30.3203,-5.8667,'airport'],
['bem','Aéroport Béni Mellal (BEM)','Béni Mellal','air',32.4000,-6.3167,'airport beni mellal'],
['gln','Aéroport Guelmim (GLN)','Guelmim','air',29.0267,-10.0503,'airport'],
['tta','Aéroport Tan-Tan (TTA)','Tan-Tan','air',28.4482,-11.1613,'airport'],
['eun','Aéroport Laâyoune-Hassan Ier (EUN)','Laâyoune','air',27.1517,-13.2192,'airport laayoune'],
['vil','Aéroport Dakhla (VIL)','Dakhla','air',23.7183,-15.9320,'airport'],
/* côte */
['eljadida','El Jadida et Mazagan','El Jadida','zone',33.2316,-8.5007,''],
['oualidia','Oualidia','Oualidia','zone',32.7340,-9.0300,'lagune'],
['safi','Safi','Safi','zone',32.2994,-9.2372,'']
];
const TYPE={air:'aeroport airport aeropuerto vol',rail:'gare station train',port:'port ferry',zone:'quartier centre',hotel:'hotel hôtel resort',site:'excursion',sabor:'sabor voyages appartement hotel logement',autre:'adresse hotel riad'};
const LABEL={air:'Aéroport',rail:'Gare',port:'Port',zone:'Quartier',hotel:'Hôtel',site:'Site',sabor:'Logement Sabor Voyages',autre:'Adresse'};
const PRIOR={air:6,rail:4,zone:4,sabor:3,hotel:2,port:2,site:1,autre:2};
const nz=s=>String(s||'').normalize('NFD').replace(/[̀-ͯ]/g,'').toLowerCase().replace(/[^a-z0-9]+/g,' ').trim();
const base=R.map((r,i)=>({id:r[0],name:r[1],city:r[2],type:r[3],lat:r[4],lng:r[5],x:r[6],rank:i}));
function all(){
  const extra=((window.SV||{}).loc||[]).map(d=>{const z=base.find(b=>b.id===d.ref)||base[0];return {id:'x-'+d.id,name:d.n,city:z.city,type:d.t||'autre',lat:z.lat,lng:z.lng,x:'',rank:-1}});
  return extra.concat(base);
}
function hay(l){return l.h||(l.h=' '+nz(l.name+' '+l.city+' '+l.x+' '+(TYPE[l.type]||'')))}
/* search: every typed word must be found; places in the city of the other end of the trip come first */
/* une faute de frappe d'une lettre passe (marakech, casablanka) : une lettre en trop, en moins ou changée */
function ed1(a,b){if(Math.abs(a.length-b.length)>1)return false;let i=0,j=0,d=0;
  while(i<a.length&&j<b.length){if(a[i]===b[j]){i++;j++;continue}if(++d>1)return false;
    if(a.length>b.length)i++;else if(b.length>a.length)j++;else{i++;j++}}
  return d+(a.length-i)+(b.length-j)<=1}
const fz=(h,t)=>t.length>=4&&h.split(' ').some(w=>w.length>=4&&(ed1(w,t)||(t.length>=5&&w.startsWith(t.slice(0,t.length-1)))));
function search(q,ctxCity,skipId,mode,fuzzy){
  const toks=nz(q).split(' ').filter(Boolean),L=all().filter(l=>l.id!==skipId&&(mode==='air'?l.type==='air':mode==='city'?l.type!=='air':true));let out=[];
  for(const l of L){
    let s=PRIOR[l.type]||0,ok=true;const h=hay(l),n=' '+nz(l.name),c=nz(l.city);
    for(const t of toks){
      if((' '+nz(TYPE[l.type]||'')+' ').includes(' '+t+' '))s+=5;
      if(l.type==='air'&&t.length===3&&n.endsWith(' '+t))s+=25;
      if(n.startsWith(' '+t))s+=9;else if(n.includes(' '+t))s+=6;else if(c.startsWith(t))s+=5;else if(h.includes(' '+t))s+=3;else if(t.length>3&&h.includes(t))s+=1;else if(fuzzy&&fz(h,t))s+=1;else{ok=false;break}
    }
    if(!ok)continue;
    if(ctxCity&&l.city===ctxCity)s+=8;
    if(!toks.length&&!ctxCity&&l.type!=='air'&&l.city!=='Marrakech')continue;
    if(!toks.length&&!ctxCity&&l.city==='Marrakech')s+=5;
    out.push({l,s});
  }
  if(!out.length&&!fuzzy&&toks.some(t=>t.length>=4))return search(q,ctxCity,skipId,mode,true);
  out.sort((a,b)=>b.s-a.s||a.l.rank-b.l.rank);
  out=out.slice(0,toks.length?8:7).map(x=>x.l);
  if(mode!=='air'&&toks.length&&String(q).trim().length>=3){
    /* la ville citée dans le texte prime (« Marrakech centre-ville » depuis Ouarzazate = Marrakech, jamais la ville de l'autre bout) */
    const qn=' '+nz(q)+' ',cited=[...new Set(base.map(b=>b.city))].filter(c=>nz(c).length>=3&&qn.includes(' '+nz(c)+' ')).sort((a,b)=>nz(b).length-nz(a).length)[0];
    const city=cited||ctxCity||(out[0]&&out[0].city)||'Marrakech',z=base.find(b=>b.city===city&&b.type==='zone')||base.find(b=>b.city===city)||base[3];
    out.push({id:'free',name:String(q).trim().slice(0,80),city,type:'autre',lat:z.lat,lng:z.lng,free:true});
  }
  return out;
}
function km(a,b){
  const r=x=>x*Math.PI/180,dl=r(b.lat-a.lat),dn=r(b.lng-a.lng);
  const h=Math.sin(dl/2)**2+Math.cos(r(a.lat))*Math.cos(r(b.lat))*Math.sin(dn/2)**2;
  return Math.max(3,Math.round(2*6371*Math.asin(Math.sqrt(h))*1.3));
}
function minutes(k){return Math.round(k<25?k/0.42+6:k<80?k/0.9+10:k/1.15+10)}
/* une ligne par ville (hors sites de la région de Marrakech et logements Sabor) : pour le tableau des villes de l'admin */
const cities=()=>{const m=new Map(),N=x=>x.normalize('NFD').replace(/[\u0300-\u036f]/g,'').toLowerCase();base.forEach(b=>{if(b.type==='sabor'||['agafay','ourika','imlil','oukaimeden','lalla takerkoust'].includes(N(b.city)))return;const c=m.get(b.city);if(!c||(b.type==='zone'&&c.t!=='zone'))m.set(b.city,{city:b.city,lat:b.lat,lng:b.lng,t:b.type})});return [...m.values()]};
window.Loc={search,km,minutes,LABEL,cities,zones:()=>base.filter(b=>b.type==='zone'||b.type==='site'),get:id=>all().find(l=>l.id===id)};
})();
