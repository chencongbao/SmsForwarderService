function openPhone(row){
 const dlg=nativeDialog, f=dlg.querySelector('form'), fields=f.querySelector('.native-fields');
 const schema=channelForms[row.provider], status=f.querySelector('[role=status]');
 const privateKeys=@json(\Chencongbao\SmsForwarderService\PhoneChannel::PRIVATE_FIELDS);
 const add=(parent,tag,text='')=>{const el=document.createElement(tag);el.textContent=text;parent.append(el);return el};
 const controls=new Map(), cards=new Map(), protectedInputs=new Map();
 const value=k=>controls.get(k)?.();
 f.reset();fields.replaceChildren();status.textContent='';
 find('#sf-native-title').textContent=schema.name;
 f.querySelector('header small').textContent=row.id?'编辑发送通道':'添加发送通道';
 f.elements.namedItem('name').value=row.name||'';
 f.elements.namedItem('enabled').checked=row.enabled!==false;
 add(fields,'small','所有登录绑定的手机均可同步启用通道的凭据。敏感字段加密保存，留空保留原值。');
 if(row.provider==='webhook'&&row.id)add(fields,'small','通道 ID　'+row.id);
 if(row.id&&row.execution!=='phone')add(fields,'small','切换通道模式时，请重新填写凭据。');
 for(const d of schema.fields){
  const k=d.key;
  if(k==='heading'){add(fields,'h5',d.label);continue}
  const card=add(fields,'div');cards.set(k,card);card.className='hook-card';
  const title=d.label||'邮箱类型';
  add(card,'b',title);
  if(d.tip)add(card,'small',d.tip);
  if(privateKeys.includes(k)){
   const saved=row.configured?.includes(k);
   const input=add(card,k==='headers'?'textarea':'input');
   input.setAttribute('aria-label',title);
   input.autocomplete='off';input.spellcheck=false;input.maxLength=8192;
   if(k==='headers')input.rows=3;
   else input.type=['webServer','webHook','webhook','callbackUrl','url_scheme','server','username','proxyUsername'].includes(k)?'text':'password';
   input.placeholder=saved?'已保存，留空保留':k==='headers'?'{"X-Example":"value"}':k==='sender_keystore'?'Base64 证书内容':d.hint||'请输入'+title;
   let clear;
   if(saved){
    const label=add(card,'label');clear=add(label,'input');clear.type='checkbox';
    label.append(' 清除已保存值');clear.onchange=()=>{input.disabled=clear.checked};
   }
   protectedInputs.set(k,{input,clear});
   continue;
  }
  const initial=row.defaults?.[k]??d.default??d.initial??(k==='level'?1:0);
  if(d.choices){
   if(d.kind==='sp'){
    const select=add(card,'select');select.setAttribute('aria-label',title);
    d.choices.forEach(label=>add(select,'option',label));select.selectedIndex=Number(initial);
    controls.set(k,()=>select.selectedIndex);
   }else{
    card.classList.add('hook-line');
    const radios=d.choices.map((label,i)=>{
     const parent=add(card,'label'), input=add(parent,'input');
     input.type='radio';input.name='choice_'+k;input.checked=Number(initial)===i;parent.append(label);return input;
    });
    controls.set(k,()=>radios.findIndex(i=>i.checked));
   }
  }else{
   const multiline=['webParams','title_template','message_card','msgTemplate','auto_copy_template'].includes(k);
   const input=add(card,multiline?'textarea':'input');input.setAttribute('aria-label',title);
   if(d.kind==='sb'){
    input.type='checkbox';input.setAttribute('role','switch');input.checked=initial===true;
    controls.set(k,()=>input.checked);
   }else{
    input.maxLength=2048;input.value=row.defaults?.[k]??d.default??'';input.placeholder=d.hint||'';
    if(multiline)input.rows=3;
    controls.set(k,()=>input.value.trim());
    if(k==='mobiles'){
     const b=add(card,'button','＋ 来源号码');b.type='button';
     b.onclick=()=>{const tag=String.fromCharCode(123,123)+'来源号码}}';if(!input.value.includes(tag))input.value+=(input.value?';':'')+tag;update()};
    }
   }
  }
 }
 function update(){
  status.textContent='';
  const show=(key,yes)=>{if(cards.has(key))cards.get(key).hidden=!yes};
  for(const k of ['proxyHost','proxyPort','proxyAuthenticator'])show(k,!!value('proxyType'));
  for(const k of ['proxyUsername','proxyPassword'])show(k,value('proxyType')&&value('proxyAuthenticator'));
  for(const k of ['sender_keystore','sender_password'])show(k,!!value('encryption_protocol'));
  for(const k of ['encryption_key','encryption_iv'])show(k,!!value('encryption_algorithm'));
  if(row.provider==='socket')for(const k of ['username','password','inMessageTopic','outMessageTopic','uriType','clientId','path','qos','retained'])show(k,value('method')===0);
  for(const k of ['at_mobiles','at_dingtalk_ids','at_user_ids','at_open_ids','toUser','toParty','toTag'])show(k,!value('at_all'));
  show('message_card',value('msg_type')===1);
  if(row.provider==='webhook'){
   const signed=value('device_signature');
   for(const key of ['method','webParams','Secret','Response','headers','proxyType'])show(key,!signed);
   if(signed)for(const key of ['proxyHost','proxyPort','proxyAuthenticator','proxyUsername','proxyPassword'])show(key,false);
  }
 }
 f.oninput=update;f.onchange=update;update();
 dlg.oncancel=e=>{if(pending)e.preventDefault()};
 dlg.onclose=()=>{f.reset();fields.replaceChildren();f.onsubmit=null};
 f.querySelector('header button').onclick=()=>{if(!pending){dlg.close();if(!row.id)picker.showModal()}};
 f.querySelector('footer button').onclick=()=>{if(!pending)dlg.close()};
 f.querySelector('[value=check]').textContent='检查配置';
 f.onsubmit=e=>{
  e.preventDefault();if(pending)return;
  const defaults={};
  for(const [k,read] of controls){
   const v=read();
   if(!cards.get(k).hidden&&v!=='')defaults[k]=v;
  }
  const protected_fields={},clear_fields=[];
  for(const [k,{input,clear}] of protectedInputs){
   if(clear?.checked){clear_fields.push(k);continue}
   if(!cards.get(k).hidden&&input.value.trim())protected_fields[k]=input.value;
  }
  if(row.id && defaults.device_signature && !row.defaults?.device_signature &&
     e.submitter?.value!=='check' && !confirm('开启设备签名会将本通道改为固定 JSON 格式，并清除原模板、密钥、自定义请求头和代理设置。建议先新建通道测试。确认继续？'))return;
  const data={protected_fields,clear_fields,execution:'phone',provider:row.provider,id:row.id||null,defaults,
   name:f.elements.namedItem('name').value.trim(),enabled:f.elements.namedItem('enabled').checked};
  return post(e.submitter?.value==='check'?'channel_check':'channel_save',data);
 };
 dlg.showModal();f.querySelector('.hook-body').scrollTop=0;f.elements.namedItem('name').focus();
}
