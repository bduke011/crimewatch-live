'use strict';
const form=document.querySelector('form'), bill=document.querySelector('#cwBill'), error=document.querySelector('#bill-error');
const number=value=>{const match=/^(HB|SB|HJR|SJR)\s*([0-9]{1,5})$/i.exec(value.trim());return match&&+match[2]>0?match[1].toUpperCase()+Number(match[2]):'';};
const external=(url)=>{if(window.CWOpenNewsReference){window.CWOpenNewsReference(url.href).catch(()=>{const output=document.querySelector('#reference-error')||error;output.textContent='Could not open the official reference. Please try again.';});}else location.href=url.href;};
form.addEventListener('submit',event=>{event.preventDefault();const value=number(bill.value);if(!value){error.textContent='Use a bill or joint resolution number, such as HB 12 or SJR 8.';bill.setAttribute('aria-invalid','true');bill.focus();return;}const url=new URL(form.action);url.searchParams.set('Bill',value);url.searchParams.set('LegSess',form.elements.LegSess.value);external(url);});
bill.addEventListener('input',()=>{error.textContent='';bill.removeAttribute('aria-invalid');});
for(const a of document.querySelectorAll('a[href^="https:"]'))a.addEventListener('click',event=>{if(!window.CWOpenNewsReference||event.ctrlKey||event.metaKey||event.shiftKey||event.altKey)return;event.preventDefault();external(new URL(a.href));});
