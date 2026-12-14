import asyncio, re, json
from playwright.async_api import async_playwright
OUT='/home/claude/qa/shots/'
BASE='http://site.test'
def last_code(pat):
    lines=open('/tmp/casnb-mail.log').read().strip().splitlines()
    for l in reversed(lines):
        m=re.search(pat, json.loads(l)['body'])
        if m: return m.group(1)
async def main():
    async with async_playwright() as p:
        b = await p.chromium.launch(executable_path='/usr/bin/google-chrome', args=['--no-sandbox','--host-resolver-rules=MAP site.test 127.0.0.1'])
        ctx = await b.new_context(viewport={'width':1280,'height':900}, extra_http_headers={'X-Test-Client-IP':'82.80.0.1'}, accept_downloads=True)
        page = await ctx.new_page()
        issues=[]
        page.on('console', lambda m: issues.append(('console',m.text)) if m.type=='error' else None)
        async def shot(name, full=False):
            txt = await page.evaluate("document.body.innerText")
            for m in re.findall(r'(Fatal error|Warning:|Notice:|Deprecated:)[^\n]{0,160}', txt): issues.append((name,m))
            await page.screenshot(path=f'{OUT}{name}.png', full_page=full)
        async def tab(t):
            await page.goto(f'{BASE}/wp-admin/admin.php?page=country-asn-block&tab={t}'); await page.wait_for_load_state('networkidle')
        await page.goto(f'{BASE}/wp-login.php')
        await page.fill('#user_login','admin'); await page.fill('#user_pass','admin')
        await page.click('#wp-submit'); await page.wait_for_load_state('networkidle')
        await page.goto(f'{BASE}/wp-admin/'); await shot('21-door-dashboard-reminder')
        await tab('setup')
        card = page.locator('section.casnb-card', has_text='prepare emergency login')
        await card.scroll_into_view_if_needed(); await card.screenshot(path=OUT+'22-door-setup-card.png')
        await tab('door'); await shot('23-door-tab-start', True)
        await page.fill('#casnb-door-mail','owner@example.org')
        await page.get_by_role('button', name='Send a confirmation code').click(); await page.wait_for_load_state('networkidle')
        code = last_code(r'code is: (\d{6})')
        await page.fill('#casnb-door-otp', code); await shot('24-door-email-code-entered', False)
        await page.get_by_role('button', name='Verify', exact=True).click(); await page.wait_for_load_state('networkidle')
        await page.get_by_role('button', name='Create my secret link').click(); await page.wait_for_load_state('networkidle')
        link = await page.locator('#casnb-door-link textarea').input_value()
        await page.locator('#casnb-door-link').scroll_into_view_if_needed(); await page.locator('#casnb-door-link').screenshot(path=OUT+'25-door-link-created.png')
        await page.get_by_role('button', name='Create my backup codes').click(); await page.wait_for_load_state('networkidle')
        codes = await page.locator('.casnb-door-codes code').all_inner_texts()
        await page.locator('#casnb-door-codes').scroll_into_view_if_needed(); await page.locator('#casnb-door-codes').screenshot(path=OUT+'26-door-codes-created.png')
        async with page.expect_download() as dl:
            await page.get_by_role('button', name='Download as a text file').click()
        d = await dl.value; await d.save_as('/tmp/codes.txt')
        await tab('door'); await shot('27-door-tab-ready', True)
        # Blocked visitor (China) on another device.
        cn = await b.new_context(viewport={'width':1280,'height':900}, extra_http_headers={'X-Test-Client-IP':'1.0.1.5'})
        cp = await cn.new_page()
        r = await cp.goto(BASE+'/wp-login.php'); blocked=r.status
        await cp.screenshot(path=OUT+'28-door-blocked-login.png')
        await cp.goto(link); await cp.wait_for_load_state('networkidle'); await cp.screenshot(path=OUT+'29-door-page.png')
        await cp.fill('#mail','owner@example.org'); await cp.get_by_role('button', name='Send code').click(); await cp.wait_for_load_state('networkidle')
        await cp.screenshot(path=OUT+'30-door-code-sent.png')
        otp = last_code(r'sign-in code is: (\d{6})')
        await cp.fill('#otp', otp); await cp.get_by_role('button', name='Check the code').click(); await cp.wait_for_load_state('networkidle')
        await cp.screenshot(path=OUT+'31-door-success.png')
        await cp.get_by_role('link', name='Continue to the WordPress login').click(); await cp.wait_for_load_state('networkidle')
        after = cp.url; ok_login = await cp.locator('#user_login').count()
        await cp.screenshot(path=OUT+'32-door-wp-login-open.png')
        # Backup-code tab on a phone, another blocked device.
        ph = await b.new_context(viewport={'width':390,'height':844}, device_scale_factor=2, extra_http_headers={'X-Test-Client-IP':'1.0.1.6'})
        pp = await ph.new_page(); await pp.goto(link); await pp.wait_for_load_state('networkidle')
        await pp.click('label[for=t-code]'); await pp.fill('#code', open('/tmp/codes.txt').read())
        await pp.screenshot(path=OUT+'33-door-paste-codes-phone.png', full_page=True)
        await pp.get_by_role('button', name='Use backup code').click(); await pp.wait_for_load_state('networkidle')
        okphone = await pp.locator('text=You are let through').count()
        await page.goto(f'{BASE}/wp-admin/'); await shot('34-door-used-notice')
        await tab('door'); await page.locator('.casnb-door-log').scroll_into_view_if_needed(); await shot('35-door-log', True)
        print(json.dumps({'blocked_before':blocked,'codes':len(codes),'download_lines':open('/tmp/codes.txt').read().count('\n'),'after_url':after,'login_form':ok_login,'phone_paste_ok':okphone,'issues':issues}))
        await b.close()
asyncio.run(main())
