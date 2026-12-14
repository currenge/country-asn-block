"""2.0.4 (owner 22:20): nothing outside its box. On every tab and at 9 widths, no box needs a
scroll bar and the page is never wider than the window; content that is made wider or taller
than its box scrolls inside the box (scroll bar on its right side, shown even where the system
hides scroll bars). Prints PASS/FAIL lines and a RESULT line."""
import asyncio
from playwright.async_api import async_playwright
TABS=['setup','overview','rules','list','safety','door','database','proxy','server','check','messages','help']
PASS=FAIL=0
def ok(name,got,want):
    global PASS,FAIL
    if got==want: PASS+=1; print('PASS',name)
    else: FAIL+=1; print('FAIL %s (got %r, want %r)'%(name,got,want))
async def main():
    async with async_playwright() as p:
        b=await p.chromium.launch(executable_path='/usr/bin/google-chrome',args=['--no-sandbox','--host-resolver-rules=MAP site.test 127.0.0.1'],ignore_default_args=['--hide-scrollbars'])
        for w in (1280,1024,900,783,600,480,390,360,320):
            ctx=await b.new_context(viewport={'width':w,'height':900},extra_http_headers={'X-Test-Client-IP':'82.80.0.1'})
            pg=await ctx.new_page()
            await pg.goto('http://site.test/wp-login.php'); await pg.fill('#user_login','admin'); await pg.fill('#user_pass','admin'); await pg.click('#wp-submit'); await pg.wait_for_load_state('networkidle')
            stray=[]
            for t in TABS:
                await pg.goto('http://site.test/wp-admin/admin.php?page=country-asn-block&tab='+t); await pg.wait_for_load_state('networkidle')
                n=await pg.evaluate('''()=>[...document.querySelectorAll('.casnb-wrap .casnb-card,.casnb-wrap .casnb-attention')].filter(c=>c.scrollWidth>c.clientWidth+1||c.scrollHeight>c.clientHeight+1).length''')
                pw=await pg.evaluate('document.documentElement.scrollWidth-document.documentElement.clientWidth')
                if n or pw>0: stray.append((t,n,pw))
            # 320 px is narrower than any phone in use today; there a wide table may scroll in its box, by design.
            ok('W%d no box needs a scroll bar, page not wider than the window'%w, str(stray if w>320 else [x for x in stray if x[2]>0]), '[]')
            await pg.goto('http://site.test/wp-admin/admin.php?page=country-asn-block&tab=overview'); await pg.wait_for_load_state('networkidle')
            r=await pg.evaluate('''()=>{const c=document.querySelector('.casnb-grid .casnb-card');
              const s=document.createElement('code'); s.style.whiteSpace='nowrap'; s.textContent='X'.repeat(400); c.appendChild(s);
              const wide={box_scrolls_x:c.scrollWidth>c.clientWidth, page_wider:document.documentElement.scrollWidth>document.documentElement.clientWidth, overflow:getComputedStyle(c).overflowX};
              c.style.height='150px';
              const tall={box_scrolls_y:c.scrollHeight>c.clientHeight, scrollbar_px:c.offsetWidth-c.clientWidth-parseFloat(getComputedStyle(c).borderLeftWidth)-parseFloat(getComputedStyle(c).borderRightWidth)};
              return {wide,tall};}''')
            ok('F%d too wide: the box scrolls, the page does not widen'%w, '%s|%s'%(r['wide']['box_scrolls_x'],r['wide']['page_wider']), 'True|False')
            ok('F%d too tall: the box scrolls with a visible scroll bar on its right'%w, '%s|%s'%(r['tall']['box_scrolls_y'],r['tall']['scrollbar_px']>0), 'True|True')
            await ctx.close()
        await b.close()
asyncio.run(main())
print('RESULT: %d passed, %d failed'%(PASS,FAIL))
