import {test,expect,type Page} from '@playwright/test'
import {execFileSync} from 'node:child_process'
import {randomUUID} from 'node:crypto'
const host=process.env.TEST_MAIL_HOST
test.skip(!host,'Run scripts/auth-browser.sh for disposable fixtures')
const pass='CineKU testing '+randomUUID()
async function emailLink(email:string,pattern:string){
 // The mail catcher has no published port. Fetch inside the Docker network.
 const read=()=>execFileSync('docker',['compose','exec','-T','web','node','--input-type=module','-e',`
 const root='http://${host}:8025/api/v1'
 const rows=(await (await fetch(root+'/messages')).json()).messages
 for(const m of rows.filter(x=>x.To.some(t=>t.Address==='${email}'))){
 const msg=await (await fetch(root+'/message/'+m.ID)).json()
 const link=msg.HTML.split('"').find(s=>s.startsWith('${process.env.GATEWAY_URL}${pattern}'))
 if(link){process.stdout.write(link.replaceAll('&amp;','&'));break}
 }`],{encoding:'utf8'})
 let link=''
 await expect.poll(()=>{link=read();return !!link},{timeout:10000}).toBe(true)
 return link
}
async function fill(page:Page,name:string,value:string){await page.locator('[name="'+name+'"]').fill(value)}
async function submit(page:Page){await page.locator('form button[type="submit"]').first().click()}
async function signup(page:Page,name:string,email:string){
 await page.goto('/register')
 await fill(page,'name',name);await fill(page,'email',email);await fill(page,'password',pass);await fill(page,'password_confirmation',pass)
 await submit(page)
 await expect(page).toHaveURL(/verify-email$/)
 await page.goto(await emailLink(email,'/api/v1/auth/email/verify/'))
 await expect(page).toHaveURL(/onboarding$/)
}
async function create(page:Page,name:string){
 await page.goto('/workspaces/new');await fill(page,'name',name);await fill(page,'slug',name.toLowerCase());await submit(page)
 await expect(page.getByRole('heading',{name,exact:true})).toBeVisible()
 return new URL(page.url()).pathname
}
async function login(page:Page,email:string,password:string){
 await page.goto('/login');await fill(page,'email',email);await fill(page,'password',password);await submit(page)
 await expect(page).toHaveURL(/workspaces$/)
}
async function post(page:Page,path:string,data:object){
 const xsrf=(await page.context().cookies()).find(c=>c.name==='XSRF-TOKEN')!
 const response=await page.request.post('/api/v1'+path,{data,headers:{Accept:'application/json','X-XSRF-TOKEN':decodeURIComponent(xsrf.value)}})
 return response.status()
}
test('real sessions, tenant boundaries, invitations, roles and password recovery',async({browser,page,request})=>{
 test.setTimeout(100000)
 const other=await browser.newPage()
 const a='owner@example.invalid',b='member@example.invalid'
 expect((await request.post('/api/v1/auth/login',{data:{}})).status()).toBe(419)
 await signup(page,'Pemilik',a);await signup(other,'Anggota Uji',b)
 const one=await create(page,'Senja')
 const two=await create(page,'Lensa')
 await page.goto('/workspaces');await page.getByRole('link',{name:/Senja/}).click()
 await expect(page).toHaveURL(new RegExp(one+'$'))
 await page.reload();await expect(page.getByRole('heading',{name:'Senja'})).toBeVisible()
 await page.getByRole('link',{name:'Undangan'}).first().click()
 await fill(page,'email',b);await page.locator('select').selectOption({label:'Viewer'})
 await submit(page);await expect(page.getByText('Undangan dikirim.').first()).toBeVisible()
 const invite=await emailLink(b,'/invitations/accept')
 await other.goto(invite);await submit(other)
 await expect(other).toHaveURL(new RegExp(one+'$'))
 await expect(other.getByRole('link',{name:'Anggota'})).toHaveCount(0)
 const root='/workspaces/'+one.split('/').pop()
 expect(await post(other,'/invitations/accept',{token:invite.split('token=')[1]})).toBe(404)
 expect(await post(other,root+'/invitations',{email:a})).toBe(403)
 await other.goto(two+'/settings/members');await expect(other).toHaveURL(/403$/)
 await page.getByRole('link',{name:'Anggota',exact:true}).first().click()
 const member=page.locator('tbody tr').filter({hasText:'Anggota Uji'})
 await member.getByLabel('Reviewer',{exact:true}).check()
 await member.getByRole('button',{name:'Simpan peran'}).click()
 await expect(page.getByText('Perubahan disimpan.').first()).toBeVisible()
 await page.getByRole('button',{name:'Keluar'}).click();await expect(page).toHaveURL(/login$/)
 await login(page,a,pass)
 const old=await browser.newPage();await login(old,a,pass)
 await page.getByRole('button',{name:'Keluar'}).click();await expect(page).toHaveURL(/login$/)
 await page.goto('/forgot-password');await fill(page,'email',a);await submit(page)
 await expect(page.getByRole('status')).toBeVisible()
 await page.goto(await emailLink(a,'/reset-password'))
 const next=pass+'1';await fill(page,'password',next);await fill(page,'password_confirmation',next);await submit(page)
 await expect(page).toHaveURL(/login$/)
 await old.reload();await expect(old).toHaveURL(/login$/)
 await login(page,a,next)
 // Exercise the same mutation in parallel from distinct sessions.
 const otherSession=await browser.newPage()
 await login(otherSession,b,pass)
 const secondRoot='/workspaces/'+two.split('/').pop()
 const roles=await (await page.request.get('/api/v1'+secondRoot+'/roles')).json()
 const viewer=roles.data.find((r:{code:string})=>r.code==='viewer')
 expect(await post(page,secondRoot+'/invitations',{email:b,role_id:viewer.id})).toBe(201)
 const link=await emailLink(b,'/invitations/accept')
 const accept=()=>({token:link.split('token=')[1]})
 expect((await Promise.all([post(other,'/invitations/accept',accept()),post(otherSession,'/invitations/accept',accept())])).sort()).toEqual([200,404])
 await login(old,a,next)
 const team=(await (await page.request.get('/api/v1'+secondRoot+'/members')).json()).data
 const target=team.find((m:{owner:boolean})=>!m.owner)
 expect(team).toHaveLength(2)
 for(const actor of [old,page])expect(await post(actor,'/auth/confirm-password',{password:next})).toBe(204)
 const transfer=()=>({member_id:target.id})
 expect((await Promise.all([post(page,secondRoot+'/transfer-ownership',transfer()),post(old,secondRoot+'/transfer-ownership',transfer())])).sort()).toEqual([204,403])
 await otherSession.close()
 await old.close();await other.close()
})
