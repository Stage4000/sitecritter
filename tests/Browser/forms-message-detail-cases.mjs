import assert from 'node:assert/strict';

export function registerMessageDetailCases({test, environment, inbox, platformOrigin, contact, submit, openMessageNavigation}) {
    for(const theme of ['light','dark']) test('Native saved message detail keeps contact and alert evidence readable at enlarged text '+theme,{timeout:45000},async t=>{
        const {page,fixture,unexpected}=await environment(t,{width:320,javascript:false});
        await page.emulateMedia({colorScheme:theme});
        const list={method:'GET',path:'/services/10/forms',customer:1};
        const note='Please provide understandable configuration information for our professional reception.';
        const seeded=await fixture({...list,seedInbox:true,seedAlertAttention:true,
            seedInboxNames:{27:'Professional visitor',28:'Archived visitor'},
            seedInboxMessages:{27:note,28:note},
            seedInboxEmails:{27:'example-visitor@example.test',28:'archive-visitor@example.test'},
            seedInboxPhones:{27:'+1 (212) 555-0114',28:'+1 (212) 555-0115'}});
        const methods=[];page.on('request',request=>methods.push(request.method()));
        for(const [state,id,name,email,phone,query] of [
            ['inbox',27,'Professional visitor','example-visitor@example.test','+1 (212) 555-0114','review=needs&alerts=attention'],
            ['archive',28,'Archived visitor','archive-visitor@example.test','+1 (212) 555-0115','view=archived&alerts=attention']
        ]){
            const detail=list.path+'/'+id;
            const beforeDownload=await fixture({...list,path:detail+'/download'});
            assert.equal(beforeDownload.status,200);
            assert.ok(beforeDownload.body.includes(note));
            assert.doesNotMatch(beforeDownload.body,/example-visitor@example.test|archive-visitor@example.test|fixture@example.test|555-011[45]/);
            const response=await page.goto(inbox+'/'+id+'?'+query);
            assert.equal(response.status(),200);
            assert.match(response.headers()['cache-control'],/private, no-store/);
            await page.waitForLoadState('load');
            await page.getByRole('heading',{name:'Message from '+name,exact:true}).waitFor();
            const reader=page.locator('.site-message-reader'),alert=page.locator('.site-message-delivery');
            assert.equal(await reader.locator('.message-body').textContent(),note);
            assert.equal(await reader.locator('.site-message-meta dd').nth(1).textContent(),'Contact');
            assert.equal(await reader.locator('.site-message-meta dd').nth(2).textContent(),email);
            assert.equal(await reader.getByRole('link',{name:'Reply by email',exact:true}).getAttribute('href'),'mailto:'+encodeURIComponent(email));
            assert.equal(await reader.getByRole('link',{name:'Call '+phone,exact:true}).getAttribute('href'),'tel:'+phone.replace(/[() .-]/g,''));
            assert.equal(await reader.getByRole('link',{name:'Download message text (.txt)',exact:true}).getAttribute('href'),detail+'/download');
            assert.match(await reader.locator('.site-message-status').innerText(),state==='archive'?/saved in your archive/:/saved in your inbox/);
            assert.match(await reader.locator('.site-message-status').innerText(),/Needs review/);
            assert.equal(await reader.getByRole('button',{name:'Mark as reviewed',exact:true}).count(),1);
            assert.equal(await reader.getByRole('button',{name:state==='archive'?'Restore to inbox':'Archive message',exact:true}).count(),1);
            const revision=await reader.locator('input[name=revision]').evaluateAll(nodes=>nodes.map(node=>node.value));
            assert.ok(revision.length>=2);
            const savedAddress=alert.getByText('Address recorded for this alert: fixture@example.test',{exact:true});
            assert.equal(await savedAddress.count(),1);
            assert.equal(await alert.getByText(state==='archive'?'Email alert wasn’t sent':'Email outcome unknown; do not resend automatically',{exact:true}).count(),1);
            assert.equal(await alert.getByText(/doesn’t confirm the alert was sent or delivered/).count(),1);
            for(const [width,scale] of [[320,200],[390,200],[768,200],[1024,200],[1280,200],[320,100],[390,100],[768,100],[1280,100]]){
                await page.setViewportSize({width,height:950});
                await page.evaluate(scale=>document.documentElement.style.fontSize=scale+'%',scale);
                const geometry=await page.evaluate(()=>{
                    const ws=document.querySelector('.site-message-detail'),bad=[],boxes=[];
                    for(const card of ws.querySelectorAll('.site-message-reader,.site-message-delivery')){
                        const bounds=card.getBoundingClientRect(),style=getComputedStyle(card);
                        boxes.push({width:bounds.width,padding:parseFloat(style.paddingInlineStart),left:bounds.left,right:bounds.right});
                        const walker=document.createTreeWalker(card,NodeFilter.SHOW_TEXT);
                        while(walker.nextNode()){
                            const node=walker.currentNode,el=node.parentElement;
                            if(!el?.getClientRects().length||el.closest('script,style,.visually-hidden,option')||
                                (el.closest('details:not([open])')&&!el.closest('summary')))continue;
                            for(const match of node.textContent.matchAll(/[A-Za-z]{5,}/g)){
                                const range=document.createRange();
                                range.setStart(node,match.index);range.setEnd(node,match.index+match[0].length);
                                const rects=[...range.getClientRects()];
                                // Contact addresses may wrap; their exact text and containment still matter.
                                const split=new Set(rects.map(r=>Math.round(r.top))).size>1&&!node.textContent.includes('@');
                                if(split||rects.some(r=>r.left<bounds.left-1||r.right>bounds.right+1))bad.push(match[0]);
                            }
                        }
                    }
                    const meta=ws.querySelector('.site-message-meta'),msg=ws.querySelector('.message-body');
                    const dt=meta.querySelector('dt'),dd=dt.nextElementSibling;
                    return{bad:[...new Set(bad)],root:ws.getBoundingClientRect().width,page:document.documentElement.scrollWidth,boxes,
                        stacked:dd.getBoundingClientRect().top>=dt.getBoundingClientRect().bottom-1,
                        font:parseFloat(getComputedStyle(msg).fontSize)};
                });
                const hint=theme+' '+state+' '+width+'/'+scale,narrow=width===320&&scale===200;
                assert.deepEqual(geometry.bad,[],hint+' ordinary words fit in the reader and alert cards');
                assert.ok(geometry.page<=width,hint+' page fits');
                assert.ok(Math.abs(geometry.font-16.8*scale/100)<.02,hint+' full original body font');
                assert.equal(geometry.stacked,width<768||(scale===200&&width===1024),hint+' actual metadata reflow');
                const readerPadding=narrow?8:(width<768?17.6:24)*scale/100;
                const alertPadding=narrow?8:20*scale/100;
                assert.ok(Math.abs(geometry.boxes[0].padding-readerPadding)<.15,hint+' reader padding');
                assert.ok(Math.abs(geometry.boxes[1].padding-alertPadding)<.15,hint+' alert padding');
                assert.ok(Math.abs(geometry.boxes[0].width-geometry.boxes[1].width)<1,hint+' aligned cards');
                if(narrow) assert.ok(Math.abs(geometry.boxes[0].width-geometry.root-16)<1,hint+' narrow cards use existing outer gutter');
                assert.ok(geometry.boxes.every(box=>box.left>=0&&box.right<=width+1),hint+' cards remain in viewport');
                assert.equal(await reader.locator('.message-body').textContent(),note);
                assert.deepEqual(await reader.locator('input[name=revision]').evaluateAll(nodes=>nodes.map(node=>node.value)),revision);
            }
            const back=page.getByRole('link',{name:state==='archive'?'Back to archive':'Back to messages',exact:true});
            const destination=new URL(await back.getAttribute('href'),platformOrigin);
            const expected=new URL(inbox+'?'+query);
            assert.equal(destination.pathname,expected.pathname);
            destination.searchParams.sort();expected.searchParams.sort();
            assert.equal(destination.search,expected.search);
            assert.equal(destination.hash,'#website-message-'+id);
            await back.press('Enter');
            await page.waitForURL(url=>url.pathname===expected.pathname&&url.hash===destination.hash);
            await page.waitForLoadState('load');
            assert.ok(await page.locator('#website-message-'+id).isVisible(),'Reading did not remove or mark this message from its current folder/filter');
            const afterDownload=await fixture({...list,path:detail+'/download'});
            assert.equal(afterDownload.body,beforeDownload.body);
            assert.deepEqual(afterDownload.state,seeded.state);
            const denied=await fixture({...list,path:detail,customer:2});
            assert.equal(denied.status,404);assert.ok(!denied.body.includes(note)&&!denied.body.includes(email));
        }
        const support=await fixture({...list,path:list.path+'/27',supportSession:true});
        assert.equal(support.status,200);
        assert.match(support.body,/Email outcome unknown/);
        assert.doesNotMatch(support.body,/Address recorded for this alert|fixture@example[.]test/);
        assert.deepEqual((await fixture(list)).state,seeded.state);
        assert.ok(methods.every(method=>method==='GET'),'Reading and native return links never submit an inbox or delivery action');
        assert.deepEqual(unexpected,[]);
    });

    const list = {method:'GET', path:'/services/10/forms', customer:1};
    const shared = 'sales+events%_@example.test';
    const historyName = 'Other messages with this email';
    for (const [width, javascript] of [[320, false], [1440, true]]) {
        test('Message history finds exact matches across folders from the website by keyboard at ' + width, {timeout:30000}, async t => {
            const {page, context, fixture, unexpected} = await environment(t, {width, javascript, colorScheme: javascript ? 'light' : 'dark'});
            const initial = await fixture({...list, seedInbox:true, seedInboxDates:true, seedInboxNames:{27:'Riley', 26:'<b>Sender</b>'},
                seedInboxEmails:{
                    28:shared, 27:shared, 26:shared, 25:'sales+eventsXYZ@example.test', 24:shared,
                    23:'SALES+events%_@example.test', 22:shared, 20:shared, 18:shared, 16:shared,
                },
                seedInboxMessages:{28:'Previous booking', 27:'New question', 26:'<img src=x> ' + 'é'.repeat(121) + 'Private tail',
                    25:'Wildcard match', 23:'Folded match', 21:'Body contains ' + shared},
                seedInboxPhones:{28:'555-0197'}});
            const requests = [];
            context.on('request', request => requests.push([request.method(), request.url()]));

            await page.goto(platformOrigin + '/services/10');
            const nav = page.getByRole('navigation', {name:'Website navigation', exact:true});
            await openMessageNavigation(page);
            await nav.getByRole('link', {name:'Messages', exact:true}).filter({visible:true}).press('Enter');
            await page.getByRole('searchbox', {name:'Search sender or message'}).fill('Riley');
            await page.getByRole('button', {name:'Search messages'}).press('Enter');
            await page.waitForURL(url => url.searchParams.get('q') === 'Riley');
            await page.locator('#website-message-27').press('Enter');
            await page.getByRole('heading', {name:'Message from Riley'}).waitFor();
            assert.doesNotMatch(await page.content(), /Previous booking|555-0197/);
            const opener = page.getByRole('link', {name:'Messages with this email', exact:true});
            const [response] = await Promise.all([page.waitForResponse(r => r.url().includes('same_email=recent')), opener.press('Enter')]);
            assert.equal(response.status(), 200);
            assert.match(response.headers()['cache-control'], /private, no-store/);
            assert.equal(response.headers()['referrer-policy'], 'no-referrer');
            const panel = page.getByRole('region', {name:historyName});
            await panel.waitFor();
            const matches = panel.getByRole('list', {name:'Matching messages'}).getByRole('link');
            const destinations = () => matches.evaluateAll(links => links.map(link => link.getAttribute('href')));
            assert.deepEqual(await destinations(), ['26','28?view=archived','24','22','20'].map(id => list.path + '/' + id));
            assert.match(await matches.nth(1).innerText(), /Archive · Needs review/);
            assert.equal(await matches.first().locator('strong').textContent(), '<b>Sender</b>');
            assert.match(await matches.first().innerText(), /<img src=x> é+…/);
            assert.doesNotMatch(await panel.innerText(), /Private tail|New question|Wildcard match|Folded match|Body contains|555-0197/);
            assert.equal(await panel.locator('img, form, input').count(), 0);
            assert.equal(await page.evaluate(() => document.activeElement.id), 'address-history');
            for (const [viewport, scale] of [[320,200], [768,200], [768,100], [width,100]]) {
                await page.setViewportSize({width:viewport, height:950});
                await page.evaluate(size => document.documentElement.style.fontSize = size + '%', scale);
                const fits = await panel.evaluate(root => document.documentElement.scrollWidth <= innerWidth
                    && [root,...root.querySelectorAll('a')].every(el => el.scrollWidth <= el.clientWidth + 1 && el.getBoundingClientRect().height >= 44));
                assert.ok(fits, 'History fits at ' + viewport + ' and ' + scale + '%');
            }

            const [archived] = await Promise.all([context.waitForEvent('page'), matches.nth(1).press('Enter')]);
            await archived.getByRole('link', {name:'Back to archive'}).waitFor();
            assert.equal(await archived.locator('.message-body').innerText(), 'Previous booking');
            assert.equal(await archived.evaluate(() => window.opener === null), true);
            await archived.close();
            await panel.getByRole('link', {name:'Older matches'}).press('Enter');
            await page.waitForURL(url => url.searchParams.get('same_email') === '20');
            assert.deepEqual(await destinations(), [18,16].map(id => list.path + '/' + id));
            await Promise.all([
                page.waitForURL(url => url.searchParams.get('same_email') === 'recent' && url.hash === '#address-history'),
                panel.getByRole('link', {name:'Newest matches'}).press('Enter'),
            ]);
            // A URL update alone is not evidence that the restored page and
            // native fragment focus are ready for the next keyboard action.
            await page.locator('#address-history:focus').waitFor();
            assert.deepEqual(await destinations(), ['26','28?view=archived','24','22','20'].map(id => list.path + '/' + id));
            await Promise.all([
                page.waitForURL(url => url.hash === '#website-message-heading'),
                panel.getByRole('link', {name:'Back to original message'}).press('Enter'),
            ]);
            assert.equal(await page.evaluate(() => document.activeElement.id), 'website-message-heading');
            await opener.press('Enter');
            await page.waitForURL(url => url.hash === '#address-history');
            await panel.getByRole('link', {name:'Close history'}).press('Enter');
            await page.waitForURL(url => url.hash === '#message-history-link');
            assert.equal(await panel.count(), 0);
            assert.equal(await opener.evaluate(el => document.activeElement === el), true);
            await page.getByRole('link', {name:'Back to messages', exact:true}).press('Enter');
            await page.waitForURL(url => url.hash === '#website-message-27' && url.searchParams.get('q') === 'Riley');
            assert.ok(requests.every(([method,url]) => method === 'GET' && !url.includes('sales')));
            assert.deepEqual((await fixture(list)).state, initial.state);
            assert.deepEqual(unexpected, []);
        });
    }

    test('Message history reconnects a new enquiry with an archived and reviewed public submission', async t => {
        const {page, context, fixture, submissions, unexpected} = await environment(t, {width:390, javascript:false});
        await page.goto(contact);
        assert.equal(await submit(page, 'Riley Park', 'Can you pencil us in for December?'), 200);
        const owner = await context.newPage();
        await owner.goto(inbox);
        await owner.getByRole('link', {name:/Riley Park/}).press('Enter');
        await owner.getByRole('button', {name:'Mark as reviewed', exact:true}).press('Enter');
        await owner.getByRole('button', {name:'Mark as needing review'}).waitFor();
        await owner.getByRole('button', {name:'Archive message', exact:true}).press('Enter');
        await owner.getByText('This message is saved in your archive.').waitFor();

        await page.goto(contact);
        assert.equal(await submit(page, 'Riley', 'Can we add film portraits?'), 200);
        assert.equal(submissions.length, 2);
        await owner.getByRole('link', {name:'Back to messages', exact:true}).press('Enter');
        await owner.getByRole('link', {name:/Riley/}).press('Enter');
        await owner.getByRole('link', {name:'Messages with this email'}).press('Enter');
        const history = owner.getByRole('region', {name:historyName});
        const result = history.getByRole('listitem');
        await result.waitFor();
        assert.match(await result.innerText(), /Can you pencil us in for December\?/);
        assert.match(await result.innerText(), /Archive · Reviewed/);
        assert.equal(await result.getByRole('link').getAttribute('href'), list.path + '/1?view=archived');
        assert.equal(await owner.locator('.message-body').innerText(), 'Can we add film portraits?');
        assert.deepEqual((await fixture(list)).state, submissions[1].state);
        assert.deepEqual(unexpected, []);
    });

    test('Message history stays off lists, Quick read and delegated sessions and handles removed pages', async t => {
        const {fixture} = await environment(t, {width:768, javascript:false});
        const initial = await fixture({...list, seedInbox:true, seedInboxEmails:{25:'invalid',26:'single@example.test'},
            seedInboxMessages:{27:'A saved enquiry', 28:'Other receipt'}, removedSource:true});
        const detail = {...list, path:list.path+'/27', queryString:'same_email=recent'};
        const history = await fixture({...detail, builderEnrolled:false});
        assert.match(history.body, /Other receipt/);
        assert.match(history.body, /Previous page/);
        const reverse = await fixture({...detail, path:list.path+'/28'});
        assert.match(reverse.body, /A saved enquiry/);
        assert.match(reverse.body, /Previous page/);
        for (const change of [{queryString:'same_email[]=recent'}, {queryString:'same_email=0'}, {queryString:'same_email=9223372036854775808'},
            {queryString:'same_email=recent&review=unknown'}, {supportSession:true}, {path:list.path+'/25'}, {customer:2}, {customer:null}, {administrator:true}]) {
            const result = await fixture({...detail, ...change});
            assert.doesNotMatch(result.body, /id="address-history"|Other receipt/);
            if (change.supportSession || change.path) assert.doesNotMatch(result.body, /message-history-link/);
        }
        const reader = await fixture({...detail,server:{HTTP_ACCEPT:'application/vnd.sitecritter.inbox-reader+json', HTTP_X_SITECRITTER_REVISION:'0'}});
        assert.equal(reader.status, 200);
        assert.equal(JSON.parse(reader.body).body, 'A saved enquiry');
        assert.doesNotMatch(reader.body, /Other receipt|same_email/);
        assert.doesNotMatch((await fixture({...list, queryString:detail.queryString})).body, /id="address-history"|same_email/);
        assert.match((await fixture({...detail, path:list.path+'/26'})).body, /No other messages use this exact address/);
        assert.match((await fixture({...detail, queryString:'same_email=1'})).body, /No older matches/);
        assert.deepEqual((await fixture(list)).state, initial.state);
    });
}
