(() => {
 const form=document.querySelector('[data-editor]');
 if(!form)return;
 const preview=document.querySelector('[data-preview]');
 const controls=form.elements;
 const image=preview.querySelector('[data-preview-image]');
 const figure=preview.querySelector('[data-preview-photo]');
 const caption=preview.querySelector('[data-preview-credit]');
 const status=form.querySelector('[data-photo-status]');
 const original=image.dataset.original;
 const originalAlt=image.alt;
 const originalCaption=caption.textContent;
 let url='';
 let selection=0;
 const reset=()=>{
  if(url){URL.revokeObjectURL(url);url='';}
  image.alt=originalAlt;
  caption.textContent=originalCaption;
  figure.hidden=!original||Boolean(controls.remove_photo?.checked);
  if(original)image.src=original;else image.removeAttribute('src');
 };
 const copy=()=>{
  preview.querySelector('[data-preview-title]').textContent=controls.title.value.trim()||'Your headline';
  preview.querySelector('[data-preview-copy]').textContent=controls.summary.value.trim()||'Your story will appear here as you write.';
  if(url){image.alt=controls.photo_alt.value;caption.textContent=controls.photo_credit.value;}
 };
 form.addEventListener('input',copy);
 controls.remove_photo?.addEventListener('change',()=>{if(!url)reset();});
 controls.photo.addEventListener('change',()=>{
  const count=++selection;
  controls.photo.setCustomValidity('');
  status.textContent='';
  reset();
  const file=controls.photo.files[0];
  if(!file)return;
  const fail=message=>{reset();status.textContent=message;controls.photo.setCustomValidity(message);};
  if(!['image/jpeg','image/png','image/webp'].includes(file.type)||file.size>4194304){fail('Choose a JPG, PNG or WebP photo no larger than 4 MB.');return;}
  const candidate=URL.createObjectURL(file); const probe=new Image();
  controls.photo.setCustomValidity('Waiting for the photo preview.');
  probe.onerror=()=>{URL.revokeObjectURL(candidate);if(count===selection)fail('This photo could not be read.');};
  probe.onload=()=>{
   if(count!==selection){URL.revokeObjectURL(candidate);return;}
   if(Math.max(probe.naturalWidth,probe.naturalHeight)>6000||probe.naturalWidth*probe.naturalHeight>12000000){
    URL.revokeObjectURL(candidate);fail('Choose a photo with at most 6,000 pixels per side and 12 megapixels.');return;
   }
   controls.photo.setCustomValidity('');
   url=candidate;image.src=url;figure.hidden=false;copy();
   status.textContent='Photo preview ready. Nothing has been uploaded yet.';
  };
  probe.src=candidate;
 });
})();
