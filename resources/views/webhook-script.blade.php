const hook=find('#sf-hook');
function openHook(row={}){
 const editor=hook.querySelector('form'),controls=editor.elements;
 const get=k=>controls.namedItem(k);
 const status=hook.querySelector('[role=status]'),headers=find('#hook-headers');
 editor.reset();headers.replaceChildren();
 hook.querySelector('header small').textContent=row.id?'编辑发送通道':'添加发送通道';
 for(const k of ['name','target'])get(k).value=row[k]||'';
 get('enabled').checked=row.enabled!==false;
 for(const k of ['method','response']){
  if(row.options?.[k]!=null)get(k).value=row.options[k];
 }
 function update(){
  find('#hook-proxy').hidden=get('proxy').value==='无代理';
  find('#hook-auth').hidden=!get('auth').checked;
  const unsupported=[];
  if(get('method').value==='GET')unsupported.push('GET');
  if(get('message').value)unsupported.push('消息模板');
  if(get('sign').value)unsupported.push('Secret 签名');
  if(headers.childElementCount)unsupported.push('Headers');
  if(!find('#hook-proxy').hidden)unsupported.push('代理');
  if(/[?#]/.test(get('target').value))unsupported.push('地址中的查询参数或片段');
  status.textContent=unsupported.length?'当前服务端不支持'+unsupported.join('、')+'，请清除后再保存。':'';
  return !unsupported.length;
 }
 editor.oninput=update;
 find('#hook-add').onclick=()=>{
  const line=document.createElement('div');
  line.style.cssText='display:grid;grid-template-columns:1fr 1fr auto;gap:6px';
  line.innerHTML='<input placeholder="Key"><input placeholder="Value"><button type="button" aria-label="删除 Header">−</button>';
  line.lastElementChild.onclick=()=>{line.remove();update()};
  headers.append(line);line.firstElementChild.focus();update()
 };
 hook.oncancel=e=>{if(pending)e.preventDefault()};
 hook.onclose=()=>{editor.reset();headers.replaceChildren();status.textContent=''};
 find('#hook-discard').onclick=()=>{if(!pending)hook.close()};
 find('#hook-back').onclick=()=>{if(!pending){hook.close();if(!row.id)picker.showModal()}};
 editor.onsubmit=e=>{
  e.preventDefault();
  if(pending||!update())return;
  const data={provider:'webhook',id:row.id||null,enabled:get('enabled').checked,options:{...row.options}};
  for(const k of ['name','target'])data[k]=get(k).value;
  for(const k of ['method','response'])data.options[k]=get(k).value;
  return post(e.submitter?.value==='check'?'channel_check':'channel_save',data);
 };
 update();hook.showModal();hook.querySelector('.hook-body').scrollTop=0;get('name').focus();
}
