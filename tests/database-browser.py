import asyncio, json, re
from playwright.async_api import async_playwright
OUT='/home/claude/qa/shots/'; BASE='http://site.test'
async def main():
    async with async_playwright() as p:
        b=await p.chromium.launch(executable_path='/usr/bin/google-chrome',args=['--no-sandbox','--host-resolver-rules=MAP site.test 127.0.0.1'])
        ctx=await b.new_context(viewport={'width':1280,'height':900},extra_http_headers={'X-Test-Client-IP':'82.80.0.1'})
        pg=await ctx.new_page(); errs=[]; issues=[]
        pg.on('pageerror', lambda e: errs.append(str(e)))
        await pg.goto(BASE+'/wp-login.php'); await pg.fill('#user_login','admin'); await pg.fill('#user_pass','admin'); await pg.click('#wp-submit'); await pg.wait_for_load_state('networkidle')
        await pg.goto(BASE+'/wp-admin/admin.php?page=country-asn-block&tab=setup'); await pg.wait_for_load_state('networkidle')
        card=pg.locator('section.casnb-card', has_text='Step 2'); await card.scroll_into_view_if_needed(); await card.screenshot(path=OUT+'50-setup-starter.png')
        step2=await card.inner_text()
        await pg.goto(BASE+'/wp-admin/admin.php?page=country-asn-block&tab=database'); await pg.wait_for_load_state('networkidle')
        txt=await pg.evaluate("document.body.innerText")
        for m in re.findall(r'(Fatal error|Warning:|Notice:|Deprecated:)[^\n]{0,160}', txt): issues.append(m)
        # open IPinfo and MaxMind how-to
        for d in await pg.locator('details.casnb-howto').all():
            await d.evaluate("e=>e.open=true")
        src=pg.locator('section.casnb-card', has_text='Source: where the database comes from')
        await src.screenshot(path=OUT+'51-database-sources-howto.png')
        loc=pg.locator('section.casnb-card', has_text='Where the database files are'); await loc.screenshot(path=OUT+'52-database-files-starter.png')
        links=await pg.locator('.casnb-howto-links a').evaluate_all("a=>a.map(x=>x.href)")
        fields=await pg.locator('#casnb-ipinfo, #casnb-mmid, #casnb-mmkey').count()
        types=await pg.locator('#casnb-ipinfo, #casnb-mmkey').evaluate_all("a=>a.map(x=>x.type)")
        print(json.dumps({'step2_mentions_starter':('two starter databases' in step2 or 'Installed.' in step2),'links':links,'fields':fields,'secret_types':types,'php_issues':issues,'js_errors':errs}))
        await b.close()
asyncio.run(main())
