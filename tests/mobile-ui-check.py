import asyncio, json, sys
from playwright.async_api import async_playwright
BASE='http://site.test'
TABS=['setup','overview','rules','list','safety','door','database','proxy','server','check','messages','help']
JS="""() => {
 const W=document.documentElement.clientWidth, out=[];
 const root=document.querySelector('.casnb-wrap')||document.querySelector('#wpbody-content');
 for (const e of root.querySelectorAll('*')) {
   const r=e.getBoundingClientRect(); if(!r.width) continue;
   if (r.right>W+1 && !e.closest('.casnb-table-scroll') && getComputedStyle(e).position!=='fixed') {
     let anc=e.parentElement, inner=false; while(anc&&anc!==root){ if(anc.getBoundingClientRect().right>W+1){inner=true;break;} anc=anc.parentElement; }
     if(!inner) out.push((e.tagName+'.'+(e.className||'')).slice(0,70)+' right='+Math.round(r.right));
   }
 }
 const nolabel=[];
 for (const f of root.querySelectorAll('input:not([type=hidden]):not([type=submit]):not([type=button]),select,textarea')) {
   if (f.offsetParent===null) continue;
   const id=f.id; const lab=(id&&document.querySelector('label[for="'+CSS.escape(id)+'"]'))||f.closest('label');
   if(!lab && !f.getAttribute('aria-label') && !f.getAttribute('aria-labelledby') && !f.title) nolabel.push((f.tagName+' name='+f.name+' type='+f.type).slice(0,80));
 }
 return {scrollW:document.documentElement.scrollWidth, W, over:out.slice(0,15), nolabel};
}"""
async def main():
    width=int(sys.argv[1]) if len(sys.argv)>1 else 390
    async with async_playwright() as p:
        b=await p.chromium.launch(executable_path='/usr/bin/google-chrome',args=['--no-sandbox','--host-resolver-rules=MAP site.test 127.0.0.1'])
        ctx=await b.new_context(viewport={'width':width,'height':900},extra_http_headers={'X-Test-Client-IP':'82.80.0.1'})
        pg=await ctx.new_page(); errs=[]
        pg.on('pageerror', lambda e: errs.append(str(e)))
        await pg.goto(BASE+'/wp-login.php'); await pg.fill('#user_login','admin'); await pg.fill('#user_pass','admin'); await pg.click('#wp-submit'); await pg.wait_for_load_state('networkidle')
        res={}
        for t in TABS:
            await pg.goto(BASE+'/wp-admin/admin.php?page=country-asn-block&tab='+t); await pg.wait_for_load_state('networkidle')
            r=await pg.evaluate(JS)
            if len(sys.argv)>2: await pg.screenshot(path='/home/claude/qa/shots/m390-'+t+'.png',full_page=True)
            res[t]=r
        print(json.dumps({'js_errors':errs,'tabs':res},indent=1))
        await b.close()
asyncio.run(main())
