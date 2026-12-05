#!/usr/bin/env node
// One generated catalog of original editorial compositions for the Builder.
// Geometry signatures are global: industry, copy, colors and mirrors do not qualify as another layout.
import {readFileSync,readdirSync,existsSync} from 'node:fs';
import {dirname,resolve} from 'node:path';
import {fileURLToPath} from 'node:url';

const widths = [[12],[6,6],[8,4],[4,4,4],[6,3,3],[3,3,3,3]];
const labels = ['full-width','equal pair','feature and aside','equal thirds','feature and two notes','four-up'];
const kits = [
 ['Education','Admissions guide','Make an application plan','process',[
  ['Read the entry requirements','Show who can apply and where families find the admissions policy.'],
  ['Check dates','List the opening date, deadline and any intake windows.'],
  ['Collect documents','Tell applicants which records are needed and how to submit them.'],
  ['Send the application','Link to the official application and explain how to confirm it arrived.'],
  ['Review next steps','Say when a response is expected and whom to contact if it is late.'],
  ['Prepare for enrollment','Explain what happens after acceptance and how to request help.'],
 ]],
 ['Professional services','Service handover','From discovery to handover','cards',[
  ['Discovery','Explain what the first conversation covers and what the client should bring.'],
  ['Scope','Describe the deliverables, exclusions and how changes are handled.'],
  ['Delivery','Outline review points and how the client can give feedback.'],
  ['Handover','List the materials, training or access the client receives.'],
  ['Support','Say what is included after delivery and how to request additional help.'],
  ['Next steps','Explain how to begin and what response time to expect.'],
 ]],
 ['Hospitality','Guest planning','Plan a smoother arrival','features',[
  ['Arrival','Explain the check-in window and what to do if you arrive late.'],
  ['Transport','List nearby transit stops, parking options and drop-off points.'],
  ['Accessibility','Describe accessible entrances and how to request accommodations.'],
  ['Meals','Share the hours and point guests to allergy and dietary information.'],
  ['Nearby essentials','Point to useful shops and practical local services.'],
  ['Departure','Give check-out guidance and a route for lost property.'],
 ]],
 ['Museums and culture','Exhibition guide','Make the most of the exhibition','faq',[
  ['Where should I start?','Give a suggested starting point and a route for shorter visits.'],
  ['Can I visit with a group?','Explain group booking and what a group leader should prepare.'],
  ['Where can I take a break?','Describe rest areas and any quiet spaces.'],
  ['Can I take photos?','Explain the venue’s photo rules and any exhibit-specific exceptions.'],
  ['What is accessible?','List available access information and who can discuss accommodations.'],
  ['Where can I learn more?','Point to reading material, talks or recordings that visitors can use afterward.'],
 ]],
 ['Nonprofit','Program accountability','How to read the program results','facts',[
  ['Reporting period','State the exact dates included in the figures.'],
  ['People served','Define the counted group and whether repeat visits are included.'],
  ['Work completed','List the services delivered and the measures used to count them.'],
  ['Sources','Name the records or survey used to calculate results.'],
  ['Limitations','Explain missing data, exclusions and limitations plainly.'],
  ['Get involved','Describe how a reader can ask questions or support the program.'],
 ]],
 ['Local government','Resident service guide','Find the right local service','cards',[
  ['Find your service','Link to the official directory and explain who each route is for.'],
  ['Prepare information','List documents or details residents should have ready.'],
  ['Request help','Provide the correct contact method and hours.'],
  ['Track an application','Describe when status updates are available and how to view them.'],
  ['Request accessible service','Explain how to request language or accessibility support.'],
  ['Resolve a problem','Provide the official escalation or feedback channel.'],
 ]],
 ['Retail','Order support','What happens after you order','process',[
  ['Order confirmation','Explain when confirmation arrives and what it includes.'],
  ['Processing','Describe how changes are handled before dispatch.'],
  ['Dispatch or pickup','List available handoff methods and notifications.'],
  ['Tracking','Tell customers where to find updates about their shipment.'],
  ['Returns','Explain where customers can read the store’s return conditions.'],
  ['Get help','Say what information to include in a support request.'],
 ]],
 ['Construction','Project readiness','Before the crew arrives','features',[
  ['Work area','Describe what can remain in place and what needs to move.'],
  ['Site access','Explain arrival times and access arrangements.'],
  ['Selections','List finishes or materials the owner must approve.'],
  ['Schedule','Share how the crew reports delays and changes to the plan.'],
  ['Protection','Explain the steps the team will take to protect adjacent areas.'],
  ['Questions','Name the point of contact for instructions during the work.'],
 ]],
 ['Clinics','Visit logistics','Plan your clinic visit','faq',[
  ['How do I make an appointment?','Describe the booking options and expected confirmation process.'],
  ['What should I bring?','List administrative documents and forms your clinic requires.'],
  ['Where do I check in?','Give the entrance, desk and parking directions.'],
  ['How does billing work?','Tell visitors whom to contact about coverage, payment and estimates.'],
  ['How can I request accommodations?','Explain the best way to arrange access or language assistance.'],
  ['What if I need to reschedule?','Share the cancellation policy and provide the official contact route.'],
 ]],
 ['Digital products','Product evaluation','Find the right fit','cards',[
  ['Core workflow','Explain who the product is for and the main job it helps with.'],
  ['Try a sample','Point to a demo and say what it lets a visitor test.'],
  ['Compatibility','List important requirements and supported formats.'],
  ['Team setup','Describe how teammates and existing work can be brought in.'],
  ['Learn the controls','Provide the starting guide and a route to useful examples.'],
  ['Get answers','Say where pricing and support details are available.'],
 ]],
];
// Preserve the legacy geometry inventory. Raw entry count is not editorial acceptance;
// the strict design ledger records reviewed blocks separately.
const layouts = [];
function build(rows, cells) {
 if (cells >= 4 && rows.length >= 2 && rows.some(r=>r.length>1)) layouts.push(rows);
 if (rows.length === 3 || cells >= 6) return;
 for (const row of widths) if (cells + row.length <= 6) build([...rows,row],cells+row.length);
}
build([],0);
layouts.sort((a,b)=>a.flat().length-b.flat().length || a.length-b.length ||
 (a.map(r=>widths.indexOf(r)).join('').localeCompare(b.map(r=>widths.indexOf(r)).join(''),'en')));
const entries=layouts.map((rows,i)=>{
 const kit=i%kits.length;
 const rhythm=rows.map(row=>labels[widths.indexOf(row)]).join(', ');
 return {id:'composition-'+rows.map(r=>r.join('-')).join('_'),kit,rows,rhythm};
});
if (entries.length!==85 || new Set(entries.map(x=>x.id)).size!==entries.length) {
 throw new Error('Composition inventory changed; review the catalog count and collision rules.');
}
// Design families live in separate source files; the editor still consumes one catalog.
const catalog = {version:1,kits,designs:entries};
const seen = new Set(entries.map(entry=>entry.id));
const directory = resolve(dirname(fileURLToPath(import.meta.url)),'../config/builder-contributions');
if (!process.argv.includes('--baseline-only') && existsSync(directory)) for (const file of readdirSync(directory).filter(name=>/^[a-z0-9-]+\.json$/.test(name)).sort()) {
 const fragment=JSON.parse(readFileSync(resolve(directory,file),'utf8'));
 if(fragment.version!==1 || !Array.isArray(fragment.kits) || !Array.isArray(fragment.designs)) throw new Error('Invalid contribution: '+file);
 const offset=catalog.kits.length;
 for(const design of fragment.designs){
  const id='composition-'+design.rows.map(row=>row.join('-')).join('_');
  if(design.id!==id || seen.has(id) || !Number.isInteger(design.kit) || design.kit<0 || design.kit>=fragment.kits.length) throw new Error('Unstable, duplicate or unbound design: '+design.id);
  seen.add(id);catalog.designs.push({...design,kit:offset+design.kit});
 }
 catalog.kits.push(...fragment.kits);
}
process.stdout.write(JSON.stringify(catalog)+'\n');
