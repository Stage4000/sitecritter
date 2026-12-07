const choices=[
 new Set(['','open','pending','resolved']),
 new Set(['','mine','unassigned']),
 new Set(['','unread','read']),
];
export function queueFilterTuple(values){
 return Array.isArray(values)&&values.length===choices.length
  &&values.every((value,index)=>typeof value==='string'&&choices[index].has(value))?[...values]:null;
}
