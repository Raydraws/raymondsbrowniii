// Renders 4:5 (1080x1350) Instagram cards for walks listed in walks.json.
// Usage: cd automation/walkcard && npm i && node render.js [outdir]
const {chromium}=require('playwright');const fs=require('fs');const path=require('path');
const esc=s=>String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;');
(async()=>{
  const out=process.argv[2]||'out';fs.mkdirSync(out,{recursive:true});
  const tpl=fs.readFileSync(path.join(__dirname,'template.html'),'utf8');
  const walks=JSON.parse(fs.readFileSync(path.join(__dirname,'walks.json'),'utf8'));
  const b=await chromium.launch();const p=await b.newPage({viewport:{width:1080,height:1350}});
  for(const w of walks){
    const stats=(w.stats||[]).slice(0,3).map(s=>`<div class=c><b>${esc(s[0])}</b><span>${esc(s[1])}</span></div>`).join('');
    const html=tpl.replace('{{NO}}',esc(w.no)).replace('{{BIG}}',esc(w.big)).replace('{{SUB}}',esc(w.sub)).replace('{{BLURB}}',esc(w.blurb)).replace('{{STATS}}',stats);
    const f=path.join(__dirname,'.tmp.html');fs.writeFileSync(f,html);
    await p.goto('file://'+f);await p.waitForTimeout(400);
    const name=`from-the-walk-${String(w.no).padStart(3,'0')}-ig-4x5.png`;
    await p.screenshot({path:path.join(out,name)});console.log(name);
  }
  fs.rmSync(path.join(__dirname,'.tmp.html'),{force:true});await b.close();
})();
