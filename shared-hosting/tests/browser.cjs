const {chromium} = require('playwright')
const assert = require('node:assert/strict')
const {createHmac} = require('node:crypto')
const {execFileSync} = require('node:child_process')
const fs = require('node:fs')
const dir = process.argv[2]
const fixture = JSON.parse(fs.readFileSync(dir+'/test.json'))
const tls = process.argv[3] === 'https'
const url = (tls ? 'https' : 'http') + '://127.0.0.1:18763'
function otp() {
  const counter = Buffer.alloc(8)
  counter.writeBigUInt64BE(BigInt(Math.floor(Date.now()/30000)))
  const digest = createHmac('sha1', Buffer.from(fixture.hex,'hex')).update(counter).digest()
  return String((digest.readUInt32BE(digest[19]&15)&0x7fffffff)%1000000).padStart(6,'0')
}
async function main() {
  const browser = await chromium.launch({executablePath:'/usr/bin/google-chrome'})
  try {
    const page = await browser.newPage({ignoreHTTPSErrors:tls,viewport:{width:390,height:844}})
    page.setDefaultTimeout(5000)
    const api = page.request
    const root = await api.get(url+'/',{maxRedirects:0})
    assert.equal(root.status(),303)
    assert.equal(root.headers().location,'/login')
    assert.match(root.headers()['cache-control'],/no-store/)
    assert.equal((await api.get(url+'/shared.css')).status(),200)
    for (const path of ['/terminal','/installer','/api','/worker.php','/config.php','/dashboard/admin']) {
      assert.equal((await api.get(url+path)).status(),404)
    }
    assert.equal((await api.get(url+'/logout')).status(),405)
    assert.equal((await api.post(url+'/login')).status(),419)
    async function layout() {
      for(const width of [390,1440]) {
        await page.setViewportSize({width,height:850})
        assert(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth))
      }
    }
    async function submit(label) {
      await Promise.all([page.waitForNavigation(),page.getByRole('button',{name:label}).click()])
    }
    async function login(password) {
      await page.fill('#username','fixture')
      await page.fill('#password',password)
      await submit('Sign in')
    }
    await page.goto(url+'/dashboard')
    assert.equal(page.url(),url+'/login')
    await layout()
    await login('incorrect')
    await page.locator('.alert-danger').waitFor()
    await login(fixture.password)
    await page.locator('#mfa_code').waitFor()
    assert.equal((await api.get(url+'/dashboard',{maxRedirects:0})).status(),303)
    if (Date.now()%30000>27000) await page.waitForTimeout(3100)
    const code = otp()
    await page.fill('#mfa_code',code)
    await submit('Verify')
    assert.equal(page.url(),url+'/dashboard')
    assert.equal((await api.post(url+'/check')).status(),419)
    const cookie = (await page.context().cookies())[0]
    if (tls) assert(cookie.secure && cookie.name==='__Host-msa')
    assert(cookie.httpOnly && cookie.sameSite==='Strict')
    await layout()
    await submit('Queue health check')
    await page.getByText('Queued for the next cron run.').waitFor()
    for(let i=0;i<2;i++) execFileSync('php',['-d','disable_functions=exec,system,passthru,proc_open,shell_exec',dir+'/site/msa-private/worker.php'])
    await page.reload()
    assert.equal(await page.getByText('Database and application file check passed').count(),1)
    await submit('Sign out')
    assert.equal(page.url(),url+'/login')
    await page.context().addCookies([cookie])
    await page.goto(url+'/dashboard')
    assert.equal(page.url(),url+'/login')
    await login(fixture.password)
    await page.fill('#mfa_code',code)
    await submit('Verify')
    await page.locator('.alert-danger').waitFor()
    for (let i=0;i<4;i++) {
      await page.fill('#mfa_code','000000')
      await submit('Verify')
    }
    await page.context().clearCookies()
    await page.goto(url+'/login')
    await login(fixture.password)
    await page.locator('.alert-danger').waitFor()
    assert.equal(await page.locator('#mfa_code').count(),0)
    console.log('PASS cross-session lockout')
    console.log('PASS restricted routes, CSRF, two factors, replay rejection, logout, cron, mobile and desktop')
  } finally { await browser.close() }
}
main().catch(error=>{console.error(error);process.exitCode=1})
