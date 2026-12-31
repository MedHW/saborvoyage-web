/* Courbe de prix des transferts : curvePrice() de transfer.js (prix affiché) = curve_price() du serveur (admin/tests/curve_test.php).
   Lancer : node tests/curve-parity.js */
const fs=require('fs'),assert=require('assert'),src=fs.readFileSync(__dirname+'/../transfer.js','utf8');
const i=src.indexOf('const CURVE='),j=src.indexOf('const conf=()=>{');assert(i>0&&j>i,'courbe introuvable');
const {curveConf,curvePrice}=new Function(src.slice(i,j)+';return {curveConf,curvePrice}')();
const cv=curveConf(null);
[[4,1,1,1,190],[4,0,1,1,140],[8,1,1,1.28,245],[30,1,1,1,335],[33,0,1,1,360],[63,0,1,1.85,1065],[185,0,1,1,1335],[230,0,1,2.15,3420],[525,0,1,1,3145],[550,0,1.1,1.28,4600],[1000,0,1,1,5385]]
 .forEach(([k,a,rf,m,w])=>assert.strictEqual(curvePrice(cv,k,!!a,rf,m),w,k+' km ×'+m));
assert.strictEqual(curveConf({b:'abc'}).b,65);assert.strictEqual(curveConf({e:5}).e,.85);assert.strictEqual(curveConf({min:-3}).min,140);assert.strictEqual(curveConf(null).amin,190);
assert.strictEqual(curveConf({on:'off'}).on,false);assert.strictEqual(curveConf(null).on,true);

/* one() : la courbe passe avant les tranches (un trajet dans la même ville ne doit pas reprendre le tableau de tranches) */
{const k=src.indexOf('function one('),e=src.indexOf('\nconst API=');assert(k>0&&e>k,'one() introuvable');
 const one=new Function('conf','bands','T','trip','vmult','kmEq','curvePrice',src.slice(k,e)+';return one')(()=>({curve:curveConf(null),rate:7.7}),()=>[{km:15,p:{berline:190}}],{kind:'air'},()=>null,()=>1,()=>0,curvePrice);
 const t=(o)=>({k:4,out:false,air:true,r:7.7,rb:7.7,short:null,lux:0,...o}),v={id:'berline'};
 assert.strictEqual(one(v,t({})),190,'hôtel près de l\'aéroport : 190 (minimum aéroport), pas la tranche');
 assert.strictEqual(one(v,t({k:67,air:false})),600,'67 km dans la zone de Marrakech : la courbe (600), pas la tranche');
 assert.strictEqual(one(v,t({short:50,air:false})),140,'prix fixe 50 : relevé à 140');
 assert.strictEqual(one({id:'minivan'},t({k:67,air:false})),770,'minivan ×1,28');
 console.log('OK one()')}
/* l'écran du admin (admin/assets/app.js) calcule la même courbe que le site */
{const a=fs.readFileSync(__dirname+'/../admin/assets/app.js','utf8'),i=a.indexOf('/*CURVE:start*/'),j=a.indexOf('/*CURVE:end*/');assert(i>0&&j>i,'courbe admin introuvable');
 const mk=raw=>new Function('rawConf',a.slice(i,j)+';return {cvConf,cvPrice}')(()=>raw);
 const {cvConf,cvPrice}=mk({}),site=curveConf(null);
 assert.deepStrictEqual(JSON.parse(JSON.stringify(cvConf())),JSON.parse(JSON.stringify(site)),'valeurs de base identiques');
 for(const air of [0,1])for(let km=1;km<=1500;km+=13)for(const m of [1,1.28,1.85,2.15])assert.strictEqual(cvPrice(cvConf(),km,!!air,m),curvePrice(site,km,!!air,1,m),km+' km ×'+m+(air?' aéroport':''));
 const c2={on:false,b:100,c:20,e:.9,a:10,min:150,amin:200,m:{minivan:1.3}},A=mk({curve:c2}).cvConf(),B=curveConf(c2);
 assert.deepStrictEqual(JSON.parse(JSON.stringify(A)),JSON.parse(JSON.stringify(B)),'configuration personnalisée identique');
 assert.strictEqual(mk({curve:{b:'abc',e:5}}).cvConf().b,65);}
console.log('OK');
