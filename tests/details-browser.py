import asyncio, json, re
from playwright.async_api import async_playwright
OUT='/home/claude/qa/shots/'; BASE='http://site.test'
async def main():
    async with async_playwright() as p:
        b=await p.chromium.launch(executable_path='/usr/bin/google-chrome',args=['--no-sandbox','--host-resolver-rules=MAP site.test 127.0.0.1'])
        ctx=await b.new_context(viewport={'width':1280,'height':900},extra_http_headers={'X-Test-Client-IP':'82.80.0.1'})
        pg=await ctx.new_page(); errs=[]
        pg.on('pageerror', lambda e: errs.append(str(e)))
        await pg.goto(BASE+'/wp-login.php'); await pg.fill('#user_login','admin'); await pg.fill('#user_pass','admin'); await pg.click('#wp-submit'); await pg.wait_for_load_state('networkidle')
        await pg.goto(BASE+'/wp-admin/plugins.php'); await pg.wait_for_load_state('networkidle')
        row=pg.locator('tr[data-slug="country-asn-block"], tr[data-plugin="country-asn-block/country-asn-block.php"]').first
        await row.screenshot(path=OUT+'40-plugins-row-details.png')
        links=await row.locator('.plugin-version-author-uri a').all_inner_texts()
        await row.locator('a.open-plugin-details-modal').click()
        await pg.wait_for_selector('#TB_iframeContent', timeout=10000); await pg.wait_for_timeout(1500)
        await pg.screenshot(path=OUT+'41-view-details-modal.png')
        fr=pg.frame_locator('#TB_iframeContent')
        has_desc=await fr.locator('section.first h3').inner_text()
        await fr.get_by_role('link', name='FAQ').click(); await pg.wait_for_timeout(500)
        faq_visible=await fr.locator('#s-frequently-asked-questions').is_visible()
        side=await fr.locator('aside').inner_text()
        gh=await fr.locator('aside a').first.get_attribute('href')
        await fr.get_by_role('link', name='Screenshots').click(); await pg.wait_for_timeout(400)
        shots=await fr.locator('#s-screenshots li a').count()
        await pg.screenshot(path=OUT+'43-view-details-screens.png')
        await pg.screenshot(path=OUT+'42-view-details-faq.png')
        # Without nonce: refused.
        r=await pg.goto(BASE+'/wp-admin/admin-ajax.php?action=casnb_details')
        print(json.dumps({'row_links':links,'first_tab':has_desc,'faq_visible':faq_visible,'tested_php':'Tested up to PHP:\n8.6' in side and '8.3.6, 8.4.28, 8.5.13, 8.6.0' in side,'github':gh,'screenshot_links':shots,'no_nonce_status':r.status,'no_nonce_body':(await pg.content())[-60:],'js_errors':errs}))
        await b.close()
asyncio.run(main())
