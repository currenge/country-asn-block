import asyncio, re, json
from playwright.async_api import async_playwright
async def main():
    async with async_playwright() as p:
        b = await p.chromium.launch(executable_path='/usr/bin/google-chrome', args=['--no-sandbox','--host-resolver-rules=MAP site.test 127.0.0.1'])
        ctx = await b.new_context(viewport={'width':1280,'height':900}, extra_http_headers={'X-Test-Client-IP':'82.80.0.1'}, accept_downloads=True)
        pg = await ctx.new_page()
        await pg.goto('http://site.test/wp-login.php'); await pg.fill('#user_login','admin'); await pg.fill('#user_pass','admin'); await pg.click('#wp-submit'); await pg.wait_for_load_state('networkidle')
        await pg.goto('http://site.test/wp-admin/admin.php?page=country-asn-block&tab=list&view=asn'); await pg.wait_for_load_state('networkidle')
        info = await pg.evaluate("""() => { const box=document.querySelector('#casnb-tbl-asn').closest('[data-casnb-scroll-rows]'); const t=box.querySelector('table'); const rows=t.tBodies[0].rows;
          let h=t.tHead.offsetHeight; for(let i=0;i<10;i++) h+=rows[i].offsetHeight;
          const r=box.getBoundingClientRect(); const visible=[...rows].filter(x=>{const q=x.getBoundingClientRect(); return q.top>=r.top+t.tHead.offsetHeight-1 && q.bottom<=r.bottom+1;}).length;
          return {rows:rows.length, client:box.clientHeight, scroll:box.scrollHeight, ten:h, visible, first:[...rows].slice(0,3).map(x=>x.cells[1].textContent+' | '+x.cells[3].textContent)} }""")
        print('scroll', json.dumps(info))
        await pg.screenshot(path='/home/claude/qa/shots/21-list-scroll.png')
        box = pg.locator('[data-casnb-scroll-rows]').first
        await box.evaluate("b => b.scrollTop = b.scrollHeight"); await pg.wait_for_timeout(200)
        print('scrolled to bottom', await box.evaluate("b => b.scrollTop > 0"))
        await box.evaluate("b => b.scrollTop = 0")
        async def col(i):
            return await pg.evaluate(f"() => [...document.querySelector('#casnb-tbl-asn').tBodies[0].rows].map(r=>r.cells[{i}].textContent.trim())")
        async def click(i):
            await pg.locator(f'#casnb-tbl-asn th[data-col="{i}"] button').click()
        await click(2); print('asn asc', (await col(2))[:3])
        await click(2); print('asn desc', (await col(2))[:3])
        await click(3); print('name asc', (await col(3))[:3])
        await click(1); print('date asc', (await col(1))[:1]); await click(1); print('date desc', (await col(1))[:1])
        async with pg.expect_download() as d:
            await pg.get_by_role('button', name=re.compile('Blocked ASNs')).first.click()
        dl = await d.value; print('download', dl.suggested_filename)
        await b.close()
asyncio.run(main())
