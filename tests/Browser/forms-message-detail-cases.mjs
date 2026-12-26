import assert from 'node:assert/strict';

export function registerMessageDetailCases({test,environment,inbox,platformOrigin}) {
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
}
