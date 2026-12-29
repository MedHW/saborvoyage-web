/* Offres flash : flash.js (prix affiché) donne les mêmes centimes que le serveur (admin/tests/flash_parity.php).
   Lancer : node tests/flash-parity.js */
const fs=require('fs'),vm=require('vm'),assert=require('assert'),cp=require('child_process'),root=__dirname+'/..';
const fx=JSON.parse(fs.readFileSync(__dirname+'/flash-fixtures.json','utf8'));
const php=JSON.parse(cp.execFileSync('php',[root+'/admin/tests/flash_parity.php'],{encoding:'utf8'}));
const noop=()=>{};
const win={SV:{flash:fx.flash,px:{}},document:{readyState:'complete',body:{appendChild:noop},createElement:()=>({}),getElementById:()=>null,addEventListener:noop,querySelectorAll:()=>[],documentElement:{classList:{add:noop,remove:noop}}},K:{findAcc:()=>null,findExc:()=>null,img:x=>x,money:x=>x},addEventListener:noop,location:{pathname:'/'},setInterval:()=>0,Intl,Date,Math,String,Array,Object,Number,JSON,parseFloat,isFinite};
win.window=win;vm.createContext(win);
vm.runInContext(fs.readFileSync(root+'/px.js','utf8'),win);vm.runInContext(fs.readFileSync(root+'/flash.js','utf8'),win);
const F=win.Flash,PX=win.PX,c=m=>Math.round(m*100);
/* les dates des essais sont en 2031 : l'heure du jour n'y joue pas */
fx.stays.forEach((s,i)=>{const r=F.stay(s.acc,s.unit,s.doc,s.base,s.a,s.b,s.guests);
  assert.strictEqual(c(r.total),php.stays[i].total_c,'séjour '+i+' total : web '+c(r.total)+' / serveur '+php.stays[i].total_c);
  assert.strictEqual(r.nights.map(n=>c(n.p)).join(),php.stays[i].nights_c.join(),'séjour '+i+' nuits')});
/* excursion : même forme que eprice() de kit.js (promotion fixe, puis offre) */
fx.excs.forEach((e,i)=>{const x=e.x,pr=x.promo||{},v=+pr.pct,on=!!pr.on&&v>=1&&v<=90,base=+x.p,price=on?Math.round(base*(100-v)/100):base;
  const fl=F.eprice(base,e.d,x.id,on?v:0,price),p=fl?fl.price:price;
  assert.strictEqual(c(p),php.excs[i].price_c,'excursion '+i+' : web '+c(p)+' / serveur '+php.excs[i].price_c)});
fx.totals.forEach((t,i)=>{const r=F.total(t.cat,t.item,t.d,t.price);assert.strictEqual(c(r.price),php.totals[i].price_c,'total '+i+' : web '+c(r.price)+' / serveur '+php.totals[i].price_c)});
console.log('OK');
