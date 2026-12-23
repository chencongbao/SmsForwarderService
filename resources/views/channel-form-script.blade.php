const nativeDialog=find('#sf-native');
function openNative(row){
 const p=row.provider, schema=channelForms[p], dlg=nativeDialog;
 const f=dlg.querySelector('form'), container=f.querySelector('.native-fields'), status=f.querySelector('[role=status]');
 const ctrl=k=>f.elements.namedItem(k);
 const node=(parent,tag,text='')=>{
  const el=document.createElement(tag);el.textContent=text;parent.append(el);return el;
 };
 const targets={sms:'mobiles',scheme:'url_scheme',email:'recipients',telegram:'chatId',ding_app:'userIds',wework_app:'toUser',feishu_app:'receive_id',socket:'address',bark:'server',gotify:'webServer'};
 const credentials={ding:'token',ding_app:'appKey',wework:'webHook',wework_app:'corpID',feishu:'webhook',feishu_app:'app_id',pushplus:'token',telegram:'apiToken',serverchan:'sendKey'};
 const optionsMap={at_all:'all',at_mobiles:'mobiles',at_dingtalk_ids:'users',at_user_ids:'users',at_open_ids:'users',msg_type:'format',title_template:'subject',nickname:'alias',parse_mode:'format',messageThreadId:'thread',receive_id_type:'receive',toParty:'party',toTag:'tag',simSlot:'sim',onlyNoNetwork:'offline',validTime:'ttl'};
 const values={msg_type:['text',p.startsWith('feishu')?'interactive':'markdown'],receive_id_type:['open_id','user_id','union_id','email','chat_id'],parse_mode:['text','HTML','MarkdownV2'],simSlot:['original','1','2'],level:['critical','active','timeSensitive','passive']};
 const cards={}, bindings={}, opts=optionFields[p], original=row.options||{};
 let address=row.target||'';
 if(p==='sms')address=address.replaceAll(',',';').replaceAll('{sender}',String.fromCharCode(123,123)+'来源号码}}');
 if(p==='scheme')address=address.replaceAll('{content}','[msg]');
 if(p==='socket')address=address.split(':')[0];
 f.reset();container.replaceChildren();status.textContent='';
 ctrl('name').value=row.name||'';ctrl('enabled').checked=row.enabled!==false;
 find('#sf-native-title').textContent=schema.name;
 f.querySelector('header small').textContent=row.id?'编辑发送通道':'添加发送通道';
 const defaults={method:p==='socket'?1:0,uriType:1,proxyType:0,website:0,encryption_protocol:0,encryption_algorithm:0};
 for(const d of schema.fields){
  const k=d.key;
  if(k==='heading'){node(container,'h5',d.label);continue}
  const card=cards[k]=node(container,'div');card.className='hook-card';
  const option=optionsMap[k]||k;
  const spec=Object.hasOwn(opts,option)?opts[option]:null;
  const direct=k===targets[p]?'target':k===credentials[p]?'key':
   ['appSecret','app_secret','secret'].includes(k)?'secret':
   k==='agentID'?'agent':p==='socket'&&k==='port'?'port':null;
  const locked=!spec&&!direct;
  const initial=spec&&row.id?(original[option]??spec[1]):direct==='target'?address:
    direct==='agent'?row.agent:direct==='port'?row.target?.split(':')[1]:d.default;
  const label=d.label||'邮箱类型';
  node(card,'b',label);
  if(locked && defaults[k]==null)node(card,'span','暂不支持').className='locked';
  if(d.tip)node(card,'small',d.tip);
  if(d.choices){
   const select=d.kind==='sp'?node(card,'select'):null;
   if(select){select.name=k;select.setAttribute('aria-label',label);select.disabled=locked}
   else card.classList.add('hook-line');
   const selected=initial!=null&&values[k]?values[k].indexOf(initial):defaults[k]??d.initial??(k==='level'?1:0);
   d.choices.forEach((title,i)=>{
    const v=values[k]?.[i]??String(i);
    const disabled=locked?i!==defaults[k]:!Object.hasOwn(spec[2],v);
    const parent=select||node(card,'label');
    const input=node(parent,select?'option':'input');
    if(select){input.textContent=title;input.selected=i===selected}
    else{input.type='radio';input.name=k;input.checked=i===selected;parent.append(title)}
    input.value=v;input.disabled=disabled;
    if(disabled)parent.title='该选项暂不支持';
   });
   if(locked && defaults[k]!=null)node(card,'small',p==='socket'?'仅支持 TCP / SSL':'仅支持当前选项');
  }else{
   const input=node(card,['message_card','msgTemplate','title_template','auto_copy_template'].includes(k)?'textarea':'input');
   input.name=k;input.disabled=locked;input.setAttribute('aria-label',label);
   if(d.kind==='sb'){
    input.type='checkbox';input.setAttribute('role','switch');input.checked=!locked&&Boolean(initial);
   }else{
    if(['key','secret'].includes(direct)||/password|pwd|keystore|encryption_key/i.test(k)){input.type='password';input.autocomplete='new-password'}
    if(['agent','port'].includes(direct)||['number','ttl','priority'].includes(spec?.[2]))input.inputMode='numeric';
    input.placeholder=row.id&&['key','secret'].includes(direct)?'留空沿用原值':d.hint||'';
    input.value=initial??'';
    if(k==='mobiles'){
     const insert=node(card,'button','＋ 来源号码');insert.type='button';
     insert.onclick=()=>{const tag=String.fromCharCode(123,123)+'来源号码}}';if(!input.value.includes(tag))input.value+=(input.value?';':'')+tag;status.textContent=''};
    }
   }
  }
  if(!locked)bindings[k]={direct,option};
 }
 const hints={sms:'手机确认后发送，请在系统短信编辑器核对卡槽。',scheme:'请在手机上确认打开应用。',email:'使用服务端邮件账户，仅支持一个收件人。',socket:'仅支持公网域名和 TLS 端口。',ding_app:'当前接口使用 AppKey 作为机器人编码，仅支持一个成员。',telegram:'使用官方接口，填写 Bot Token。'};
 if(hints[p])node(container,'small',hints[p]);
 if(['bark','gotify'].includes(p)&&row.id)node(container,'small','仅显示服务地址，密钥已隐藏。更换时请填写完整地址。');
 function update(){
  status.textContent='';
  const show=(k,on)=>{if(cards[k])cards[k].hidden=!on};
  for(const k of ['proxyHost','proxyPort','proxyAuthenticator','proxyUsername','proxyPassword','sender_keystore','sender_password','encryption_key','encryption_iv'])show(k,false);
  if(p==='socket')for(const k of ['inMessageTopic','outMessageTopic','clientId','path','qos','retained','username','password'])show(k,false);
  if(cards.at_all)for(const k of ['at_mobiles','at_dingtalk_ids','at_user_ids','at_open_ids'])show(k,!ctrl('at_all').checked);
  if(cards.msg_type){
   show('message_card',ctrl('msg_type').value==='interactive');
   show('title_template',ctrl('msg_type').value!=='text');
  }
 }
 f.oninput=update;f.onchange=update;update();
 dlg.oncancel=e=>{if(pending)e.preventDefault()};
 dlg.onclose=()=>{f.reset();container.replaceChildren()};
 f.querySelector('header button').onclick=()=>{if(!pending){dlg.close();if(!row.id)picker.showModal()}};
 f.querySelector('footer button').onclick=()=>{if(!pending)dlg.close()};
 f.onsubmit=e=>{
  e.preventDefault();if(pending)return;
  const data={id:row.id||null,provider:p,name:ctrl('name').value.trim(),enabled:ctrl('enabled').checked,options:{...original}};
  data.target=row.target||data.name;
  try{
   for(const [k,{direct,option}] of Object.entries(bindings)){
    const input=ctrl(k),v=input.type==='checkbox'?input.checked:input.value.trim();
    if(direct)data[direct]=v;else data.options[option]=v;
   }
   if(p==='sms')data.target=data.target.replaceAll(';',',').replaceAll(String.fromCharCode(123,123)+'来源号码}}','{sender}');
   if(p==='scheme')data.target=data.target.replaceAll('[msg]','{content}');
   if(p==='socket'){data.target+=':'+data.port;delete data.port}
   if(['ding','wework','feishu'].includes(p)&&data.key?.includes('://')){
    const u=new URL(data.key);
    const hosts={ding:'oapi.dingtalk.com',wework:'qyapi.weixin.qq.com',feishu:'open.feishu.cn'};
    if(u.protocol!=='https:'||u.hostname!==hosts[p])throw Error('请检查 Webhook 地址');
    data.key=p==='feishu'?u.pathname.split('/').filter(Boolean).pop():u.searchParams.get(p==='ding'?'access_token':'key');
    if(!data.key)throw Error('地址中缺少密钥');
   }
   if(['bark','gotify'].includes(p)&&(!row.id||data.target!==row.target)){
    const u=new URL(data.target);
    if(u.protocol!=='https:'||u.username||u.password||u.hash||u.port)throw Error('请使用 HTTPS 公网地址');
    data.key=p==='gotify'?u.searchParams.get('token'):u.pathname.split('/').filter(Boolean).pop();
    if(!data.key)throw Error('请填写含密钥的完整服务地址');
    data.target=p==='gotify'?u.origin+u.pathname.replace(/\/message\/?$/,'').replace(/\/$/,''):u.origin+u.pathname.replace(/\/[^/]+\/?$/,'');
   }
   return post(e.submitter?.value==='check'?'channel_check':'channel_save',data);
  }catch(err){status.textContent=err.message}
 };
 dlg.showModal();f.querySelector('.hook-body').scrollTop=0;ctrl('name').focus();
}
