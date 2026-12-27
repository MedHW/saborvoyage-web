/* Compare le prix des nuits calculé par px.js (site et admin) avec celui du serveur (surge_test.php les a écrits dans le fichier donné).
   Uso: node tests/surge-parity.js <fichier.json> */
const fs=require('fs');
global.window=global;
require('../px.js');
const A=global.PX;global.PX=undefined;
require('../admin/assets/px.js');
const B=global.PX;
const j=JSON.parse(fs.readFileSync(process.argv[2],'utf8'));
let bad=0;
for(const [d,exp] of Object.entries(j.nights)){
  for(const [nm,P] of [['site',A],['admin',B]]){
    const got=P.night(j.doc,j.base,d,j.rules).p;
    if(got!==exp){bad++;if(bad<10)console.log('DIFF',nm,d,'serveur',exp,'js',got)}
  }
}
console.log(bad?bad+' différences':'OK '+Object.keys(j.nights).length+' nuits identiques');
process.exit(bad?1:0);
