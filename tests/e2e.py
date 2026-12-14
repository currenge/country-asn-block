import asyncio, sys, re, json
from playwright.async_api import async_playwright
OUT='/home/claude/qa/shots/'
BASE='http://site.test'
ADMIN_IP='82.80.0.1'
async def main():
    import os; os.makedirs(OUT, exist_ok=True)
    async with async_playwright() as p:
        b = await p.chromium.launch(executable_path='/usr/bin/google-chrome', args=['--no-sandbox','--host-resolver-rules=MAP site.test 127.0.0.1'])
        ctx = await b.new_context(viewport={'width':1280,'height':900}, extra_http_headers={'X-Test-Client-IP':ADMIN_IP}, accept_downloads=True)
        page = await ctx.new_page()
        issues=[]
        async def shot(name, full=False):
            txt = await page.evaluate("document.body.innerText")
            for m in re.findall(r'(Fatal error|Warning:|Notice:|Deprecated:)[^\n]{0,160}', txt): issues.append((name,m))
            await page.screenshot(path=f'{OUT}{name}.png', full_page=full)
        async def tab(t):
            await page.goto(f'{BASE}/wp-admin/admin.php?page=country-asn-block&tab={t}'); await page.wait_for_load_state('networkidle')
        async def click(text):
            await page.get_by_role('button', name=text).first.click(); await page.wait_for_load_state('networkidle')
        await page.goto(f'{BASE}/wp-login.php')
        await page.fill('#user_login','admin'); await page.fill('#user_pass','admin')
        await page.click('#wp-submit'); await page.wait_for_load_state('networkidle')
        await page.goto(f'{BASE}/wp-admin/plugins.php'); await shot('01-plugins-menu')
        await tab('setup'); await shot('02-setup-first-run', True)
        await click(re.compile('nginx or another proxy')); await shot('03-setup-after-proxy-choice')
        await click(re.compile(r'Yes, .* is my address')); 
        btn = page.get_by_role('button', name=re.compile('Download'))
        if await btn.count():
            await btn.first.click(); await page.wait_for_load_state('networkidle')
        await shot('04-setup-database-downloaded', True)
        await page.check('input[name=attribution_mode][value=footer]'); await click(re.compile('Save credit choice'))
        await shot('05-setup-ready', True)
        await tab('rules')
        await page.fill('[data-casnb-search]', 'China'); await page.keyboard.press('Enter')
        await page.fill('[data-casnb-asn-text]', 'AS24940, 16276 as14061 ASN 63949')
        await page.locator('[data-casnb-asn-add]').first.click()
        await page.wait_for_timeout(300)
        await shot('06-rules-filled', False)
        await page.check('input[name=enabled][type=checkbox]') if await page.locator('input[name=enabled][type=checkbox]').count() else None
        await page.get_by_role('button', name='Save changes').first.click(); await page.wait_for_load_state('networkidle')
        await shot('07-rules-saved-trial')
        await tab('overview'); await shot('08-overview-trial', True)
        await click(re.compile('keep the new rules')); await tab('overview'); await shot('09-overview-on', True)
        await tab('list'); await shot('10-lists-export', True)
        csvs={}
        for view,label in [('asn','Blocked ASNs'),('asn','All rules'),('countries','Blocked countries')]:
            await page.goto(f'{BASE}/wp-admin/admin.php?page=country-asn-block&tab=list&view={view}'); await page.wait_for_load_state('networkidle')
            async with page.expect_download() as d:
                await page.get_by_role('button', name=re.compile('^'+re.escape(label))).first.click()
            dl = await d.value; path = await dl.path(); csvs[label]=open(path,encoding='utf-8-sig').read()
        await page.goto(f'{BASE}/wp-admin/admin.php?page=country-asn-block&tab=list&view=countries'); await shot('10b-lists-countries', True)
        json.dump(csvs, open('/home/claude/qa/csvs.json','w'), indent=1, ensure_ascii=False)
        await tab('safety'); await shot('11-safety', True)
        await tab('database')
        await page.check('input[name="extra_sources[]"][value=iptoasn]')
        await page.get_by_role('button', name='Save changes').first.click(); await page.wait_for_load_state('networkidle')
        await shot('12-database', True)
        await page.fill('[data-casnb-test-ip]', '2606:4700:4700::1111'); await page.click('[data-casnb-test-go]'); await page.wait_for_selector('table.casnb-compare')
        await page.locator('table.casnb-compare').scroll_into_view_if_needed(); await shot('12b-database-compare')
        print('compare table', await page.evaluate("[...document.querySelectorAll('table.casnb-compare tr')].map(r=>[...r.cells].map(c=>c.textContent).join(' | '))"))
        await tab('proxy'); await shot('13-ip-detection', True)
        await tab('server'); await shot('14-server-level', True)
        await tab('check'); await shot('15-server-check-empty', True)
        await page.fill('#casnb-check-answer', open('/tmp/step1.out').read()); await click('Read the answer')
        await shot('16-server-check-results', True)
        await page.locator('details summary', has_text='existing-blocks').first.click()
        await shot('17-server-check-report', True)
        if await page.get_by_role('button', name='Download CSV').count():
            async with page.expect_download() as d:
                await page.get_by_role('button', name='Download CSV').first.click()
            dl=await d.value; print('report download ok', (await dl.path()) is not None)
        await tab('messages'); await shot('18-messages', True)
        await tab('help'); await shot('19-help', True)
        # Blocked visitor from China
        v = await b.new_context(viewport={'width':1280,'height':800}, extra_http_headers={'X-Test-Client-IP':'1.0.1.1'})
        vp = await v.new_page(); r = await vp.goto(BASE+'/'); print('CN visitor status', r.status)
        await vp.screenshot(path=OUT+'20-block-page.png')
        r = await vp.goto(BASE+'/.well-known/acme-challenge/test123'); print('CN visitor acme status (expect 404)', r.status, (await vp.content())[:120].replace('\n',' '))
        r = await vp.goto(BASE+'/.well-known/acme-challenge/x?rest_route=/wp/v2/users'); print('CN visitor acme+rest_route (expect 403)', r.status)
        r = await vp.goto(BASE+'/?rest_route=/wp/v2/users'); print('CN visitor rest users (expect 403)', r.status)
        u = await b.new_context(extra_http_headers={'X-Test-Client-IP':'81.2.69.142'}); up=await u.new_page(); r=await up.goto(BASE+'/'); print('UK visitor status', r.status)
        print('ISSUES', issues)
        await b.close()
asyncio.run(main())
