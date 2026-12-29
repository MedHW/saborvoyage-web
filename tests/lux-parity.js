/* Supplément « hôtels de luxe » : luxFare() de transfer.js (prix affiché) donne le même résultat que lux_fare() du serveur (admin/tests/lux_test.php).
   Lancer : node tests/lux-parity.js */
const fs=require('fs'),assert=require('assert'),src=fs.readFileSync(__dirname+'/../transfer.js','utf8');
const i=src.indexOf('function luxFare('),j=src.indexOf('/* short trip inside one city');assert(i>0&&j>i,'luxFare introuvable');
const CAT={'mk-fourseasons':{lat:31.6090,lng:-8.0170},'mk-mamounia':{lat:31.6209,lng:-7.9972}};
const luxFare=new Function('Loc','num',src.slice(i,j)+';return luxFare')({get:id=>CAT[id]},v=>{const x=parseFloat(String(v).replace(',','.'));return isFinite(x)&&x>=0&&v!==''&&v!=null?x:null});
const RAK={lat:31.6069,lng:-8.0363},FS={n:'Four Seasons',lat:31.6096,lng:-8.0218,r:200,ref:'mk-fourseasons',on:true},c=l=>({lux:l});
const at=(la,ln)=>({lat:la,lng:ln});
assert.strictEqual(luxFare(RAK,CAT['mk-fourseasons'],c(null)),0,'sans liste');
const one={on:true,price:50,list:[FS]};
assert.strictEqual(luxFare(RAK,CAT['mk-fourseasons'],c(one)),50,'lieu du catalogue (ref)');
assert.strictEqual(luxFare(CAT['mk-fourseasons'],RAK,c(one)),50,'au départ');
assert.strictEqual(luxFare(RAK,at(31.6096,-8.0218),c(one)),50,'point Google');
assert.strictEqual(luxFare(RAK,at(31.6096+0.00135,-8.0218),c(one)),50,'à 150 m');
assert.strictEqual(luxFare(RAK,at(31.6096+0.0054,-8.0218-0.006),c(one)),0,'à plus de 600 m');
assert.strictEqual(luxFare(RAK,at(31.6340,-8.0100),c(one)),0,'hôtel hors liste');
const two={on:true,price:50,list:[FS,{n:'La Mamounia',lat:31.6209,lng:-7.9972,r:150,price:80}]};
assert.strictEqual(luxFare(CAT['mk-fourseasons'],CAT['mk-mamounia'],c(two)),80,'deux hôtels : une fois, le plus élevé');
assert.strictEqual(luxFare(RAK,CAT['mk-fourseasons'],c({on:true,price:50,list:[{...FS,on:false}]})),0,'hôtel désactivé');
assert.strictEqual(luxFare(RAK,CAT['mk-fourseasons'],c({on:false,price:50,list:[FS]})),0,'règle désactivée');
console.log('OK');
