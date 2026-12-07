const clock=value=>{
 if(typeof value!=='string'||!/^([01][0-9]|2[0-3]):[0-5][0-9]$/.test(value))return null;
 return Number(value.slice(0,2))*60+Number(value.slice(3));
};
export function quietHours(start,end){
 const from=clock(start),to=clock(end);
 return from===null||to===null||from===to?null:{start,end,from,to};
}
export function inQuietHours(schedule,minute){
 if(!schedule||!Number.isInteger(minute)||minute<0||minute>1439)return false;
 const {from,to}=schedule;
 return from<to?minute>=from&&minute<to:minute>=from||minute<to;
}
