export function registerForumReportSearchCases({test, assert, environment, keyboard, fits, origin, root}) {
    for (const width of [320,1440]) test(`search, page, resolve and return to matching Forum reports without JavaScript at ${width}px`, {timeout:90000}, async t => {
        const {page, fixture} = await environment(t,width,false);
        await page.emulateMedia({colorScheme:width===320?'dark':'light'});
        const csrf = {_csrf:'forum-browser-token'};
        assert.equal((await fixture({method:'POST',path:root+'/categories/1/threads/new',form:{...csrf,action:'save',category_revision:'1',create_key:'a'.repeat(32),title:'Triage subject',body:'Opening message'}})).status,303);
        for(let id=1;id<=28;id++) assert.equal((await fixture({method:'POST',path:root+'/threads/1/report',form:{...csrf,thread_revision:'1',category_revision:'1',create_key:id.toString(16).padStart(32,'0'),reason:id<=27?'Queue needle 100%_! issue':'Unrelated issue'}})).status,303);
        const reports=origin+root+'/reports';
        const initial=await fixture({path:root+'/reports'});
        const oldest=width===320;
        await page.goto(reports+'?before=5');
        const search=page.getByRole('searchbox',{name:'Search thread titles or report reasons',exact:true});
        await search.fill('100%_!');
        if(oldest) await page.getByLabel('Report order',{exact:true}).selectOption('oldest');
        await keyboard(page,page.getByRole('button',{name:'Search reports',exact:true}));
        await page.waitForURL(reports+'?state=open&q=100%25_%21&sort='+(oldest?'oldest':'newest'));
        assert.equal(await page.getByRole('link',{name:'Review report for Triage subject',exact:true}).count(),25);
        const firstId=oldest?1:27;
        const firstRow=page.locator('#report-reference-'+firstId).locator('..');
        const savedReported=initial.reports.find(row=>Number(row.id)===firstId).created_at;
        assert.equal(await firstRow.locator('time[data-report-time="reported"]').getAttribute('datetime'),savedReported.replace(' ','T'));
        assert.match(await firstRow.innerText(),/Reported [A-Z][a-z]{2}/);
        assert.equal(await firstRow.locator('time[data-report-time="decision"]').count(),0);
        await fits(page);
        if(process.env.FORUM_REPORT_SEARCH_EVIDENCE) await page.screenshot({path:process.env.FORUM_REPORT_SEARCH_EVIDENCE+'/queue-'+width+'.png',fullPage:true});
        await keyboard(page,page.getByRole('link',{name:oldest?'Newer reports':'Older reports',exact:true}));
        await page.waitForURL(reports+'?state=open&q=100%25_%21'+(oldest?'&sort=oldest&after=25':'&before=3'));
        assert.equal(await page.getByRole('link',{name:'Review report for Triage subject',exact:true}).count(),2);
        await keyboard(page,page.getByRole('link',{name:'Review report for Triage subject',exact:true}).first());
        const detail=reports+(oldest?'/26?queue_state=open&queue_after=25&queue_q=100%25_%21&queue_sort=oldest':'/2?queue_state=open&queue_before=3&queue_q=100%25_%21');
        await page.waitForURL(detail);
        await page.getByLabel('Reason for this decision', {exact:true}).fill('Reviewed from filtered results');
        await keyboard(page,page.getByRole('button',{name:'Resolve report',exact:true}));
        await page.getByRole('button',{name:'Reopen report',exact:true}).waitFor();
        assert.equal(page.url(),detail);
        await keyboard(page,page.getByRole('link',{name:'Back to owner reports',exact:true}));
        await page.waitForURL(reports+(oldest?'?state=open&q=100%25_%21&sort=oldest&after=25':'?state=open&before=3&q=100%25_%21'));
        assert.equal(await page.getByRole('link',{name:'Review report for Triage subject',exact:true}).count(),1);
        await keyboard(page,page.getByRole('link',{name:'Resolved reports',exact:true}));
        assert.equal(await search.inputValue(),'100%_!');
        assert.equal(await page.getByLabel('Report order',{exact:true}).inputValue(),oldest?'oldest':'newest');
        assert.equal(await page.getByRole('link',{name:'Review report for Triage subject',exact:true}).count(),1);
        const state=await fixture({path:root+'/reports?state=resolved&q=100%25_%21'});
        assert.deepEqual(state.reports,initial.reports);
        assert.equal(state.reportDecisions.length,initial.reportDecisions.length+1);
        const resolvedRow=page.locator('#report-reference-'+(oldest?26:2)).locator('..');
        const last=state.reportDecisions.at(-1);
        assert.equal(await resolvedRow.locator('time[data-report-time="decision"]').getAttribute('datetime'),last.created_at.replace(' ','T'));
        assert.match(await resolvedRow.innerText(),/Resolved [A-Z][a-z]{2}/);
        assert.doesNotMatch(await resolvedRow.innerText(),/Reviewed from filtered results/);
        await page.locator('html').evaluate(el=>el.style.fontSize='200%');
        await fits(page);
    });
    test('an empty category does not imply the whole Forum report queue is empty',async t=>{
        const {page, fixture}=await environment(t,320,false);
        const csrf={_csrf:'forum-browser-token'};
        assert.equal((await fixture({method:'POST',path:root+'/categories/1/threads/new',form:{...csrf,action:'save',category_revision:'1',create_key:'c'.repeat(32),title:'Report outside the category',body:'Opening message'}})).status,303);
        assert.equal((await fixture({method:'POST',path:root+'/threads/1/report',form:{...csrf,thread_revision:'1',category_revision:'1',create_key:'d'.repeat(32),reason:'Report to review'}})).status,303);
        assert.equal((await fixture({method:'POST',path:root+'/categories/new',form:{...csrf,action:'save',name:'Empty report category',description:'Synthetic'}})).status,303);
        const reports=origin+root+'/reports';
        const response=await page.goto(reports+'?state=open&category=2&sort=oldest');
        assert.equal(response?.status(),200);
        const empty=page.getByRole('region',{name:'No open reports in this category',exact:true});
        assert.equal(await empty.count(),1);
        assert.equal(await page.getByRole('link',{name:'Review report for Report outside the category'}).count(),0);
        await keyboard(page,empty.getByRole('link',{name:'Show open reports in all categories',exact:true}));
        await page.waitForURL(reports+'?state=open&sort=oldest');
        assert.equal(await page.getByRole('link',{name:'Review report for Report outside the category'}).count(),1);
        await fits(page);
    });
    test('copy a Forum report reference into private exact search and keep current status',async t=>{
        const {page,fixture}=await environment(t,320,false);
        const csrf={_csrf:'forum-browser-token'};
        assert.equal((await fixture({method:'POST',path:root+'/categories/1/threads/new',form:{
            ...csrf,action:'save',category_revision:'1',create_key:'a'.repeat(32),title:'Same thread',body:'Opening message',
        }})).status,303);
        for(const id of [1,2]){
            assert.equal((await fixture({method:'POST',path:root+'/threads/1/report',form:{
                ...csrf,thread_revision:'1',category_revision:'1',create_key:String(id).repeat(32),reason:'Identical report',
            }})).status,303);
        }
        const reports=origin+root+'/reports';
        await page.goto(reports+'?category=1&sort=oldest');
        const search=page.getByRole('searchbox',{name:'Search thread titles or report reasons',exact:true});
        await search.fill('#1');
        await keyboard(page,page.getByRole('button',{name:'Search reports',exact:true}));
        await page.waitForURL(url=>url.searchParams.get('q')==='#1');
        const link=page.getByRole('link',{name:'Review report for Same thread',exact:true});
        assert.equal(await link.count(),1);
        assert.equal(await link.getAttribute('aria-describedby'),'report-reference-1');
        assert.equal(await page.locator('#report-reference-2').count(),0);
        await keyboard(page,link);
        await page.waitForURL(url=>url.pathname.endsWith('/reports/1'));
        await page.getByText(/Report #1 · Reported/).waitFor();
        await keyboard(page,page.getByRole('link',{name:'Back to owner reports',exact:true}));
        await page.waitForURL(url=>url.pathname===root+'/reports'&&url.searchParams.get('q')==='#1');
        await keyboard(page,page.getByRole('link',{name:'Resolved reports',exact:true}));
        const noMatch=page.getByRole('region',{name:'No matching reports',exact:true});
        await noMatch.getByText(/No report with that reference matches this view/).waitFor();
        assert.equal(await search.inputValue(),'#1');
        const allCategories=noMatch.getByRole('link',{name:'Look for this reference in all categories',exact:true});
        const allUrl=new URL(await allCategories.getAttribute('href'),origin);
        assert.deepEqual(Object.fromEntries(allUrl.searchParams),{state:'resolved',q:'#1',sort:'oldest'});
        await keyboard(page,noMatch.getByRole('link',{name:'Check open reports for this reference',exact:true}));
        await link.waitFor();
        assert.deepEqual(Object.fromEntries(new URL(page.url()).searchParams),{category:'1',q:'#1',sort:'oldest'});
        assert.equal((await fixture({path:root+'/reports?q=%231',customer:2})).status,404);
        await fits(page);
    });
    test('invalid Forum report search recovers without broad results or unsafe result markup',async t=>{
        const {page,fixture}=await environment(t,390);
        const reports=origin+root+'/reports';
        await page.goto(reports+'?q%5B%5D=bad');
        await page.getByRole('alert').filter({hasText:'No report results are shown'}).waitFor();
        assert.equal(await page.getByRole('link',{name:/Review report for/}).count(),0);
        const search=page.getByRole('searchbox',{name:'Search thread titles or report reasons',exact:true});
        assert.equal(await search.getAttribute('aria-invalid'),'true');
        await search.fill('<script>');
        await keyboard(page,page.getByRole('button',{name:'Search reports',exact:true}));
        await page.getByRole('heading',{name:'No matching reports',exact:true}).waitFor();
        assert.equal(await search.inputValue(),'<script>');
        await keyboard(page,page.getByRole('link',{name:'Clear search',exact:true}));
        await page.getByRole('heading',{name:'No open reports',exact:true}).waitFor();
        assert.equal((await fixture({path:root+'/reports?q=private',customer:2})).status,404);
        assert.equal((await fixture({path:root+'/reports?q=private',roles:['member']})).status,404);
        await fits(page);
    });
}
