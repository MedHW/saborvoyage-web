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
console.log('OK');
