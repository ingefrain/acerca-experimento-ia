const {chromium}=require('playwright');
const fs=require('node:fs'),path=require('node:path'),assert=require('node:assert/strict');
(async()=>{
 const browser=await chromium.launch({channel:'msedge',headless:true});
 try {
  for(const width of [320,360,390]) {
   const ctx=await browser.newContext({viewport:{width,height:800}});
   const page=await ctx.newPage();
   await ctx.route('**/*',async route=>{
    const u=new URL(route.request().url());
    if(u.pathname.startsWith('/assets/'))return route.fulfill({path:path.resolve(__dirname,'../../public'+u.pathname)});
    return route.fulfill({contentType:'text/html',body:fs.readFileSync(process.env.SITE_PREVIEW_DIRECTORY+'/demo.html','utf8')});
   });
   await page.goto('https://efra.biz/identity-fixture');
   await page.waitForSelector('#acerca-demo-dialog[open]');
   assert.equal(await page.locator('#acerca-demo-continue').evaluate(e=>e===document.activeElement),true);
   assert.equal(await page.locator('#acerca-demo-dialog a').getAttribute('href'),'https://acerca.mx');
   assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth),false);
   await page.screenshot({path:process.env.SITE_SCREENSHOT_DIRECTORY+`/demo-${width}.png`,fullPage:true});
   await page.getByRole('button',{name:'Seguir en la demo'}).click();
   await page.evaluate(()=>{const field=document.createElement('input');field.name='fixture';document.querySelector('main').append(field)});
   await page.locator('input[name=fixture]').fill('Dato ficticio');
   assert.equal(await page.locator('input[name=fixture]').inputValue(),'Dato ficticio');
   await page.reload();assert.equal(await page.locator('#acerca-demo-dialog').evaluate(e=>e.open),false);
   assert.equal(await page.locator('#acerca-demo-banner').isVisible(),true);
   const second=await ctx.newPage();await second.goto('https://efra.biz/identity-fixture');
   assert.equal(await second.locator('#acerca-demo-dialog').evaluate(e=>e.open),false);
   const cookie=(await ctx.cookies()).find(c=>c.name==='acerca_demo_welcome');assert(cookie.secure);assert.equal(cookie.expires,-1);
   console.log(`PASS ${width}px: focus, layout, dismissal, reload, second tab, session cookie`);await ctx.close();
  }
 } finally {await browser.close()}
})().catch(e=>{console.error(e);process.exit(1)});
