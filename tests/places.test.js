/* Recherche de lieux : liste locale (loc.js), proxy Google (places.php avec un faux Google) et formulaire (navigateur).
   Lancer :  php -S 127.0.0.1:8081 &  puis  PORT=8081 node tests/places.test.js   (playwright requis ; php dans le PATH)
   Aucun appel réel à Google : places.php lit « places_base » dans un config.php de test. */
const {chromium}=require('playwright');const assert=require('assert');const fs=require('fs'),os=require('os'),path=require('path'),cp=require('child_process'),vm=require('vm');
const ROOT=path.join(__dirname,'..'),PORT=process.env.PORT||8081,SHOT=process.env.SHOT||'';
const log=[];const ok=(n)=>{log.push(n);console.log('  ✔ '+n)};

/* ---------- A. liste locale ---------- */
const sb={window:{}};vm.createContext(sb);vm.runInContext(fs.readFileSync(path.join(ROOT,'loc.js'),'utf8'),sb);const Loc=sb.window.Loc;
const names=(q,city,skip,mode)=>Loc.search(q,city||'',skip||'',mode===undefined?'':mode).map(x=>x.name);
const has=(arr,re)=>arr.some(n=>re.test(n));
{ /* le bug : depuis Ouarzazate centre, « Marrakech centre » doit sortir (aucun filtre « aéroport seulement ») */
  const r=names('marrakech centre','Ouarzazate','oz-centre','');assert(has(r,/Marrakech centre-ville|Guéliz|Jemaa/),'Marrakech centre absent : '+r);ok('Ouarzazate → « marrakech centre » : proposé');
  const a=names('marrakech centre','Ouarzazate','oz-centre','air');assert(!has(a,/centre/),'le mode aéroport ne doit montrer que des aéroports');
  for(const [q,re] of [['ouarzazate',/Ouarzazate/],['gueliz',/Guéliz/],['medina',/Jemaa|Médina/],['jemaa el fna',/Jemaa/],['essaouira',/Essaouira/],['fes',/Fès/],['fès gare',/Gare de Fès/],['tanger',/Tanger/],['casablanca',/Casablanca/],['casa voyageurs',/Casa-Voyageurs/],['gare marrakech',/Gare de Marrakech/],['mamounia',/Mamounia/],['marrakesh',/Marrakech/],['marakech',/Marrakech/],['casablanka',/Casablanca/],['agadir',/Agadir/],['rabat',/Rabat/],['ouarzazat',/Ouarzazate/]]){
    const r=names(q,'','','');assert(has(r.filter(x=>!/^.*$/.test('')),re)||has(r,re),q+' → '+r);}
  ok('villes, quartiers, gares, hôtels, fautes de frappe');
  for(const q of ['RAK','CMN','aeroport marrakech','airport casablanca','OZZ','menara']){const r=names(q,'','','air');assert(r.length&&has(r,/Aéroport/),q+' → '+r)}ok('aéroports par code ou nom');
  assert.strictEqual(Loc.search('zzzqq','','','').length,0,'texte absurde : aucune proposition inventée');ok('texte absurde : aucune proposition (jamais de point inventé)');
}

/* ---------- B. places.php avec un faux Google ---------- */
const tmp=fs.mkdtempSync(path.join(os.tmpdir(),'svp-')),pub=path.join(tmp,'public_html'),priv=path.join(tmp,'sabor-private');fs.mkdirSync(pub);fs.mkdirSync(priv);
fs.copyFileSync(path.join(ROOT,'places.php'),path.join(pub,'places.php'));
fs.writeFileSync(path.join(tmp,'mock.php'),`<?php
$u=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);file_put_contents(__DIR__.'/calls.log',$_SERVER['REQUEST_METHOD'].' '.$_SERVER['REQUEST_URI'].' '.($_SERVER['HTTP_X_GOOG_FIELDMASK']??'').' '.file_get_contents('php://input')."\\n",FILE_APPEND);
header('Content-Type: application/json');
if($u==='/v1/places:autocomplete'){$b=json_decode(file_get_contents('php://input'),true);$q=mb_strtolower($b['input']);
 if($q==='boom'){http_response_code(403);echo json_encode(['error'=>['status'=>'PERMISSION_DENIED','message'=>'x','details'=>[['reason'=>'API_KEY_SERVICE_BLOCKED']]]]);exit;}
 $s=[];
 if(str_contains($q,'marrakech'))$s=[
  ['placePrediction'=>['placeId'=>'P1','types'=>['locality','political'],'structuredFormat'=>['mainText'=>['text'=>'Marrakech'],'secondaryText'=>['text'=>'Maroc']]]],
  ['placePrediction'=>['placeId'=>'P2','types'=>['airport'],'structuredFormat'=>['mainText'=>['text'=>'Aéroport Marrakech Ménara'],'secondaryText'=>['text'=>'Marrakech, Maroc']]]],
  ['placePrediction'=>['placeId'=>'P3','types'=>['train_station'],'structuredFormat'=>['mainText'=>['text'=>'Gare de Marrakech'],'secondaryText'=>['text'=>'Marrakech, Maroc']]]],
  ['placePrediction'=>['placeId'=>'P4','types'=>['lodging'],'structuredFormat'=>['mainText'=>['text'=>'La Mamounia'],'secondaryText'=>['text'=>'Avenue Bab Jdid, Marrakech, Maroc']]]],
  ['placePrediction'=>['placeId'=>'P1b','types'=>['locality'],'structuredFormat'=>['mainText'=>['text'=>'Marrakech'],'secondaryText'=>['text'=>'Maroc']]]]];
 echo json_encode(['suggestions'=>$s]);exit;}
if(str_starts_with($u,'/v1/places/')){echo json_encode(['location'=>['latitude'=>31.6295,'longitude'=>-7.9811],'addressComponents'=>[['longText'=>'Préfecture de Marrakech','types'=>['administrative_area_level_2']],['longText'=>'Marrakech','types'=>['locality']]]]);exit;}
http_response_code(404);echo '{}';`);
const MP=PORT*1+11,PP=PORT*1+12;
const mock=cp.spawn('php',['-S','127.0.0.1:'+MP,path.join(tmp,'mock.php')],{stdio:'ignore'}),pp=cp.spawn('php',['-S','127.0.0.1:'+PP,'-t',pub],{stdio:'ignore'});
const sleep=ms=>new Promise(r=>setTimeout(r,ms));
const getj=async(u)=>{const r=await fetch(u,{headers:{Referer:'http://127.0.0.1:'+PP+'/'}});return {s:r.status,j:await r.json()}};
const cleanup=()=>{try{mock.kill();pp.kill()}catch(e){}};
(async()=>{
await sleep(900);
fs.writeFileSync(path.join(priv,'config.php'),`<?php return ['google_key'=>'AIza'.str_repeat('a',35),'places_daily'=>6,'places_base'=>'http://127.0.0.1:${MP}'];`);
const base='http://127.0.0.1:'+PP+'/places.php';
let r=await getj(base+'?q=ma&s=abc');assert.deepStrictEqual(r.j,{r:[]});ok('moins de 3 lettres : aucune requête');
r=await getj(base+'?q=Marrakech+centre&s=abc&l=fr');assert.strictEqual(r.s,200);
const L=r.j.r;assert(!L.some(x=>/Aéroport/.test(x.name)),'un aéroport Google ne doit pas passer (ils viennent de notre liste)');
assert.strictEqual(L[0].name,'Marrakech');assert.strictEqual(L[0].city,'Marrakech','la ville ne doit pas devenir « Maroc »');assert.strictEqual(L[0].kind,'Ville');
assert.strictEqual(L.filter(x=>x.name==='Marrakech').length,1,'doublons');
assert(L.find(x=>x.name==='Gare de Marrakech').kind==='Gare');assert(L.find(x=>x.name==='La Mamounia').type==='hotel');ok('Google : ville, gare, hôtel typés ; aéroport retiré ; doublon fusionné');
r=await getj(base+'?q=Marrakech+centre&s=abc&l=ar');assert.strictEqual(r.j.r[0].kind,'مدينة');r=await getj(base+'?q=Marrakech+centre&s=abc&l=xx');assert.strictEqual(r.j.r[0].kind,'Ville');ok('langues FR/EN/ES/AR, langue inconnue → FR');
const calls=()=>fs.readFileSync(path.join(tmp,'calls.log'),'utf8').trim().split('\n');
const n0=calls().length;await getj(base+'?q=marrakech+centre&s=zzz&l=fr');assert.strictEqual(calls().length,n0,'la 2e fois doit venir du cache');ok('cache : pas de 2e appel Google');
const ac=calls().find(x=>x.includes('autocomplete'));assert(/suggestions\.placePrediction\.placeId,suggestions\.placePrediction\.structuredFormat,suggestions\.placePrediction\.types/.test(ac)&&!/locationBias/.test(ac)&&/"sessionToken":"abc"/.test(ac)&&/"includedRegionCodes":\["ma"\]/.test(ac),ac);ok('champs minimaux, jeton de session, Maroc seul, aucun biais vers l\'autre bout');
r=await getj(base+'?id=P1&s=abc&l=fr');assert.deepStrictEqual(r.j,{lat:31.6295,lng:-7.9811,city:'Marrakech'});ok('détails : ville = « locality », pas « Préfecture de Marrakech »');
assert(calls().some(x=>x.includes('/v1/places/P1')&&/\bX?\s?location,addressComponents/.test(x)||/location,addressComponents/.test(x)));
r=await getj(base+'?q=boom&s=abc');assert.strictEqual(r.s,502);assert.strictEqual(r.j.error,'google');ok('erreur Google → 502 (le site passe sur OpenStreetMap)');
for(let i=0;i<8;i++)r=await getj(base+'?q=essaouira'+i+'&s=abc');assert.strictEqual(r.s,503);assert.strictEqual(r.j.error,'quota');ok('plafond journalier atteint → 503 « quota »');
r=await fetch(base+'?q=marrakech',{headers:{Referer:'https://evil.example/'}});assert.strictEqual(r.status,403);ok('autre site refusé');
cleanup();

/* ---------- C. formulaire dans le navigateur (390 px) ---------- */
const b=await chromium.launch(),p=await b.newPage({viewport:{width:390,height:844}});const errs=[];p.on('pageerror',e=>errs.push(e.message));
await p.route(/photon\.komoot\.io/,r=>r.abort());await p.route(/places\.php/,r=>r.fulfill({status:503,json:{error:'off'}}));await p.route(/\/api\/distance/,r=>r.abort());await p.route(/rates\.php/,r=>r.fulfill({json:{rates:{EUR:0.092},updated:'2026-12-15',src:'t'}}));
await p.goto('http://127.0.0.1:'+PORT+'/index.html');await p.waitForFunction(()=>window.SV&&window.Transfer&&window.Loc);
await p.evaluate(()=>{SVgo('transfert')});await p.waitForSelector('[data-ac=from]');await p.waitForLoadState('networkidle');await p.waitForTimeout(600);
const typeIn=async(k,t,re)=>{const src=(re||/./).source;for(let n=0;n<3;n++){await p.click('[data-ac='+k+']');await p.fill('[data-ac='+k+']','');await p.fill('[data-ac='+k+']',t);const got=await p.waitForFunction(([k,src])=>{const i=document.querySelector('[data-ac='+k+']'),u=i&&i.closest('.tb-ac').querySelector('.tb-list');return !!u&&[...u.querySelectorAll('li[role=option]')].some(x=>new RegExp(src).test(x.innerText.replace(/\s+/g,' ')))},[k,src],{timeout:n<2?2500:5000}).then(()=>true,()=>false);if(got)break}await p.waitForTimeout(250)};   /* se espera a la propuesta esperada y se reintenta: a veces la lista se reconstruye o la escritura se pierde (fallo intermitente en CI, sin relación con los precios) */
const opts=async k=>p.$$eval('[data-ac='+k+']',(i)=>{const ul=i[0].closest('.tb-ac').querySelector('.tb-list');return [...ul.querySelectorAll('li[role=option]')].map(x=>x.innerText.replace(/\s+/g,' '))});
const pickFirst=async(k)=>{await p.press('[data-ac='+k+']','ArrowDown');await p.press('[data-ac='+k+']','Enter')};
/* mode « Transfert aéroport » par défaut : Ouarzazate centre → Marrakech centre */
await typeIn('from','ouarzazate centre',/Ouarzazate centre/);let o=await opts('from');assert(o.some(x=>/Ouarzazate centre/.test(x)),o.join('|'));
await p.evaluate(()=>0);await pickFirst('from');
await typeIn('to','marrakech centre',/Marrakech centre-ville|Guéliz|Jemaa/);o=await opts('to');assert(o.some(x=>/Marrakech centre-ville|Guéliz|Jemaa/.test(x)),'destination absente : '+o.join(' | '));ok('navigateur : Ouarzazate centre → « marrakech centre » apparaît (mode aéroport par défaut)');
if(SHOT)await p.screenshot({path:SHOT});
await pickFirst('to');
const st=await p.evaluate(()=>({kind:Transfer.state.kind,from:Transfer.state.from&&Transfer.state.from.name,to:Transfer.state.to&&Transfer.state.to.name}));assert.strictEqual(st.kind,'city','deux lieux non-aéroport = transfert ville');assert(/Ouarzazate/.test(st.from)&&/Marrakech/.test(st.to));ok('le type passe tout seul à « Transfert ville »');
/* l'autre sens : depuis un aéroport, la destination propose tout sauf les aéroports */
await p.evaluate(()=>{const T=Transfer.state;T.from=Loc.get('rak');T.to=null;T.kind='air'});await p.evaluate(()=>SVgo('transfert'));await p.waitForSelector('[data-ac=to]');
await typeIn('to','marrakech');o=await opts('to');assert(o.length&&!o.some(x=>/Aéroport/.test(x)),o.join('|'));ok('depuis un aéroport : destination sans aéroports');

{ /* bug « Ouarzazate → Marrakech centre-ville à 130 MAD » : plus aucune entrée libre, jamais de point hérité de l'autre bout */
  for(const q of ['Marrakech centre-ville','mon riad','Hotel Atlas Essaouira','zzz']){const r=Loc.search(q,'Ouarzazate','oz-centre','');assert(!r.some(x=>x.free||x.id==='free'),q+' : entrée libre présente');}
  const r=Loc.search('Marrakech centre-ville','Ouarzazate','oz-centre','');assert.strictEqual(r[0].id,'mk-centre');ok('« Marrakech centre-ville » depuis Ouarzazate = le vrai point de Marrakech, sans entrée libre');
}
/* ---------- D. l'image d'accueil seulement quand le départ est un aéroport ---------- */
const greetCount=async(from,to)=>{await p.evaluate(([f,t])=>{const T=Transfer.state;T.dist=null;T.from=Loc.get(f);T.to=Loc.get(t);T.kind=Loc.get(f).type==='air'||Loc.get(t).type==='air'?'air':'city';T.step='pay';T.veh=SV.fleet[0];T.c.fn='Ana';T.c.ln='Lopez';Transfer.page()},[from,to]);await p.waitForTimeout(700);return p.evaluate(()=>{return {sec:document.querySelectorAll('.tgreet').length,img:document.querySelectorAll('img[src*="accueil-chauffeur"],.tg-ph img').length,pancarte:/pancarte/i.test(document.getElementById('view').innerText)}})};
let g=await greetCount('rak','mk-gueliz');assert.strictEqual(g.sec,1);assert(g.img>=1);ok('aéroport → ville : image avec pancarte');
g=await greetCount('mk-gueliz','rak');assert.strictEqual(g.sec,0);assert.strictEqual(g.img,0);ok('ville → aéroport : pas d\'image');
g=await greetCount('oz-centre','mk-gueliz');assert.strictEqual(g.sec,0);assert.strictEqual(g.img,0);ok('Ouarzazate → Marrakech : pas d\'image');
await p.evaluate(()=>{Transfer.state.step='opt';Transfer.page()});const txt=await p.evaluate(()=>document.getElementById('view').innerText);assert(!/pancarte/i.test(txt),'« pancarte » hors aéroport');ok('aucune mention de pancarte hors aéroport');
/* ---------- E. texte tapé SANS choisir dans la liste : jamais de point hérité de l'autre bout ---------- */
for(const [fa,fb,q] of [['oz-centre','mk-centre','Marrakech centre-ville'],['mk-centre','oz-centre','Ouarzazate centre'],['ca-centre','mk-centre','marrakech'],['es-medina','ag-centre','agadir centre'],['fe-ville','mk-centre','marrakech centre']]){
  const r=await p.evaluate(async([fa,fb,q])=>{const T=Transfer.state;T.dist=null;T.from=Loc.get(fa);T.to=null;T.kind='city';Transfer.redraw&&Transfer.redraw();
    const f=document.querySelector('.tb-row')&&document.querySelector('form')||document;const i=document.querySelector('[data-ac=to]');const a=document.querySelector('[data-ac=from]');if(a)a.value=Loc.get(fa).name;i.value=q;
    i.closest('form').dispatchEvent(new Event('submit',{cancelable:true,bubbles:true}));await new Promise(r=>setTimeout(r,600));
    const t=Transfer.state.to;return t?{id:t.id,lat:t.lat,lng:t.lng,city:t.city}:null},[fa,fb,q]);
  assert(r&&r.id===fb&&r.id!=='free',fa+' → « '+q+' » : '+JSON.stringify(r));
  const a=await p.evaluate(id=>Loc.get(id),fa);assert(Math.hypot(r.lat-a.lat,r.lng-a.lng)>.5,'destination collée à l\'origine : '+JSON.stringify(r));}
ok('texte tapé sans choisir : résolu vers le bon lieu, jamais hérité (5 paires)');
assert.deepStrictEqual(errs,[]);await b.close();console.log('OK ('+log.length+' vérifications)');
})().catch(e=>{cleanup();console.error(e);process.exit(1)});
