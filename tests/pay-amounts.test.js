/* Montants à payer : une seule source (K.split), mise à jour à chaque changement de formule, code promo conservé.
   Lancer :  php -S 127.0.0.1:8081 &  puis  PORT=8081 node tests/pay-amounts.test.js  (playwright requis) */
const {chromium}=require('playwright');const assert=require('assert');
const PORT=process.env.PORT||8081,URL='http://127.0.0.1:'+PORT+'/index.html',SHOT=process.env.SHOT||'';
(async()=>{
const b=await chromium.launch(),p=await b.newPage({viewport:{width:390,height:844}});
const errs=[];p.on('pageerror',e=>errs.push(e.message));
await p.route(/rates\.php/,r=>r.fulfill({json:{rates:{EUR:0.092},updated:'2026-12-15',src:'t'}}));
await p.route(/api\/promo\/check/,r=>r.fulfill({json:{ok:true,type:'pct',value:10,scope:['exc']}}));
await p.goto(URL);await p.waitForFunction(()=>window.SV&&window.K&&window.Promo);
/* 1. K.split : parité avec le serveur (acompte = round(net×30/100) en centimes) */
const bad=await p.evaluate(()=>{let n=0;for(let c=1000;c<400000;c+=137){const s=K.split(c/100,0,'dep');if(Math.round(s.dep*100)!==Math.round(c*30/100)||Math.abs(s.due+s.rest-s.net)>1e-9)n++}return n});
assert.strictEqual(bad,0,'K.split diverge du serveur');
/* 2. excursion : le bloc « à payer maintenant » suit la formule */
const id=await p.evaluate(()=>SV.exc[0].id);
await p.evaluate(id=>K.openBooking('exc',K.findExc(id)),id);
const due=()=>p.evaluate(()=>document.querySelector('.k-due').innerText.replace(/\s+/g,' '));
const full=await due();assert(/À payer maintenant 760 MAD/.test(full),full);
await p.click('input[value=dep]',{force:true});
const dep=await due();assert(/À payer maintenant 228 MAD/.test(dep)&&/532 MAD/.test(dep),dep);
await p.click('input[value=full]',{force:true});assert(/760 MAD/.test(await due()));
/* 2b. promotion fixe (sans code) : prix réduit dans le total et le bloc à payer, comme exc_price() côté serveur */
const cid=await p.evaluate(()=>SV.exc.find(x=>x.promo&&x.promo.on).id);
const ep=await p.evaluate(id=>K.eprice(K.findExc(id)),cid);assert.strictEqual(ep.price,Math.round(ep.base*(100-ep.pct)/100));assert(ep.pct>0);
await p.click('.k-x,[data-close]',{force:true}).catch(()=>{});
await p.evaluate(id=>K.openBooking('exc',K.findExc(id)),cid);
assert(new RegExp('À payer maintenant '+(ep.price*2)+' MAD').test(await due()),await due());
await p.evaluate(()=>K.openBooking('exc',K.findExc(SV.exc[0].id)));
/* 3. code promo : appliqué, il reste après changement de formule, retour arrière et rechargement */
await p.click('[data-go="2"]');
await p.fill('[data-promo-in]','ABCDEFGH');await p.click('[data-promo-go]');await p.waitForSelector('[data-promo-off]');
const txt=()=>p.evaluate(()=>document.querySelector('.k-bk-sheet,body').innerText);
assert(/Code appliqué : −10 %/.test(await txt()));assert(/À payer maintenant 684 MAD/.test(await due()));
await p.click('[data-go="1"]');await p.click('input[value=dep]',{force:true});
assert(/À payer maintenant 205[.,]2 MAD/.test(await due()),await due());
await p.click('[data-go="2"]');assert(await p.$('[data-promo-off]'),'code perdu après retour');
if(SHOT)await p.screenshot({path:SHOT});
await p.reload();await p.waitForFunction(()=>window.Promo);
await p.evaluate(id=>K.openBooking('exc',K.findExc(id)),id);await p.click('[data-go="2"]');
assert(await p.$('[data-promo-off]'),'code perdu après rechargement');
await p.click('[data-promo-off]');assert(!(await p.$('[data-promo-off]')),'Retirer ne fonctionne pas');
assert.deepStrictEqual(errs,[]);console.log('OK');await b.close()})().catch(e=>{console.error(e);process.exit(1)});
