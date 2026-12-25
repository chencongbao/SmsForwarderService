# SmsForwarderService

Laravel 9 / PHP 8.1+ / Dcat Admin 2。独立 Composer 包，不依赖支付模型，不执行订单匹配、入账或回调。

## 本地安装与升级

当前工作树包含全局规则和通道功能，尚未发布。v1.0.0 不包含本次改动。测试环境使用 Laravel 9.52.23、Dcat Admin 2.2.3-beta、PHP 8.1 和独立的 SQLite 数据库。新建环境时先核对框架依赖的安全公告和升级方案。

本地开发时在宿主 Composer 中注册本包的 path 仓库并启用 symlink。此路径应指向包含本文件的独立仓库。发布正式标签后再用可访问的 VCS 仓库和正式版本更新宿主锁文件。不要将本地 path 锁文件单独部署到服务器。

    composer config repositories.sms-forwarder path packages/chencongbao/SmsForwarderService
    composer require chencongbao/sms-forwarder-service:dev-main
    php artisan sms-forwarder:install

包使用 Laravel 自动发现。安装命令发布配置并执行包内迁移，也支持标准 artisan migrate。迁移前备份数据库，保留原 APP_KEY、迁移历史和现有表。旧版已执行的绑定与全局规则迁移沿用原文件名，旧设备设置表存在时不会重建。已有宿主若使用自定义设备所有者字段，必须在升级前设置 owner_column 为现有字段名，不要在安装后随意变更。

管理员入口默认在 Dcat 菜单底部显示，只对超级管理员开放，不写权限表。宿主如需在开发工具下显示，可将 menu_in_helpers 设为 true，并在超级管理员菜单构建时分发 admin.helper-nodes 事件，参数为父节点 ID，将返回的节点列表合并到同一个菜单树。菜单、规则编辑器、设备配置、通道、同步和日志由包提供。

## 账号接入与事件

默认支持独立配对和二维码。可选账号登录由宿主绑定 DeviceOwner 接口，lockName 在事务中锁定并校验账号，active 校验存量设备所有者。宿主将已经通过身份认证和限流的 POST 路由指向 DeviceBinding::bind。未绑定账号适配器时，拒绝账号绑定和已有账号设备的访问。包不读取宿主用户表或处理订单。

所有设备共用短信、通话、应用规则与发送通道。通话仅在手机筛选。手机需要确认对应来源及接收方。启用高级通道参数需 managed_version 3 或更高，不兼容的旧设备会停用上报。检查配置只校验字段，不发送真实消息。设备配置单独控制重试，修改时保留宿主自定义字段。

在系统设置填写 API 的 HTTPS 根地址（无路径），或配置 SMS_FORWARDER_URL，默认 APP_URL。反代必须传递正确 host 和协议，宿主 API 白名单需允许该域名。请关闭对这三个 API 的请求体、响应体和认证头记录，不在生产开启调试。手机端填相同域名申请，管理员对照手机输入八位配对码；或后台生成有效期五分钟的单次二维码，手机扫码后确认域名。可关闭公开申请，仅用二维码。

来源授权默认空。设备配置中启用后，手机同步并确认具体规则，另需开启对应系统权限和客户端转发开关。修改配置会立即使旧授权失效。设备页可在授权后同步本机号码。新版 Android 前台服务每 60 秒发送心跳，系统休眠、断网或限制后台运行可能造成延迟。最后心跳满 3 分钟显示异常，满 5 分钟离线。管理后台每 30 秒刷新当前页状态，显示最近 24 小时内最新 20 条离线告警和恢复通知。退出与切换账号不产生故障告警。宿主应每分钟运行 Laravel 调度，执行 sms-forwarder:maintain，清理超过 24 小时的待审核设备及超过保留期的消息和日志。上线时同步更新服务包和路由缓存，并确认设备已升级，旧版 15 分钟心跳会导致误报。设备撤销后旧密钥失效，已保存历史记录按保留期清理。

## 协议 v1

POST /api/sms-forwarder/v1/{register,heartbeat,pulse,logout,message,apps,diagnostics}，application/json，应用清单请求最大 1 MiB，其余请求最大 64 KiB。register 提交 id (UUID)、name、secret（手机生成 32 字节随机数的小写十六进制字符串）、可选 token。必须经 HTTPS，禁用重定向。服务端加密保存设备密钥和消息正文。返回 pending 或 active。配对码为 HMAC-SHA256(secret, "pair:"+id) 前八位十六进制大写。

其他请求带 X-Device、X-Time（秒）、X-Nonce（每次新 UUID）、X-Signature。签名为 HMAC-SHA256，以 secret 文本为键，依次用 LF 拼接 POST、完整绝对路径（无域名和查询参数）、id、时间、nonce、原始 body 的 SHA256 小写十六进制，无尾换行。容差 300 秒。heartbeat 携带 accepted 版本（未确认填 0）、battery、network、version、sims，响应含 status、revision、enabled 和 rules。响应包含 pulse=true 时启用轻量签名心跳 pulse 和退出 logout，二者请求体均为 {}。退出成功后原密钥失效。message 携带 message_id（重试不变）、type、source、content、received_at（秒）、revision，可选 title / slot。按设备和消息 UUID 在保留期内去重。示例见 tests/run.php。

事件位于 Chencongbao\\SmsForwarderService\\Events。SmsReceived、NotificationReceived 提供 deviceId、messageId、payload；DeviceOnline、DeviceOffline 提供 deviceId。在事务完成后同步派发。监听失败记录 listener.failed，不自动重放；消费者须独立保证幂等和对账。设备声明的消息不是付款凭证。

## 测试与回退

安装开发依赖后运行 composer test，使用临时配置和内存 SQLite，不读取宿主业务库。上线前另行验证 MySQL、权限、HTTPS、调度、设备离线与撤销。出现未授权上报、计数不符或异常流量时先停用入口并撤销绑定。卸载时先备份、停用调度和移除开发工具中的菜单接入，再移除 Composer 依赖并重建缓存。保留数据表和 APP_KEY，迁移 down 会删除全部包数据，不可直接在业务库试跑。


### 设备应用管理

升级时先应用 000007 迁移创建 sfs_device_apps，再刷新服务包和路由缓存。设备列表的应用管理默认跟随全局增强设置。选择单独设置后，应用清单同步、应用类型、本地预加载和通知清除范围以该绑定的配置为准。恢复全局仅移除配置覆盖，保留最后一次已授权的清单。

清单同步默认关闭。启用后，手机用户在设备信息页同步时预览应用名称、包名和类型。首次授权后，完整设备同步会检查清单变化，变化时通过签名 apps 请求上传。手动同步会重新发送，轻量心跳不扫描。扩大范围或重新登录需再次授权，可在手机权限管理撤销。后台只保存最近一份加密清单。切换金主后使用独立绑定。通知清除仍需机主核对。回滚时先恢复兼容的服务包并停用新接口，保留数据表以免丢失单独配置和清单。

### 全天转发及诊断

开启后全天使用已确认的来源、条件和通道。通用设置与单条规则不再限制时间或星期。旧规则同步给旧版手机时使用 00:00 至 00:00 和空星期，避免旧客户端继续过滤。

上线前运行包迁移 000008，更新路由缓存及定时任务，再升级手机。设备列表 → 查看日志 → 诊断显示处理时间、类型、结果和上报时间。手机仅对已启用且已授权的短信和应用通知记录诊断。签名 diagnostics 请求每批最多 100 条，仅包含随机事件编号、时间、类型和预定义结果，不包含消息内容和来源。最近 500 条未确认事件加密保存在本机，联网后随心跳或设备同步补传。退出清除未上报队列。后台按消息保留期清理。回滚需先恢复服务端与客户端旧版本，保留诊断表。若需要恢复原时段，发布前备份旧配置。

### Android 版本管理

分发平台公开产品 luckypay-forwarder 后，后台按包名、架构和构建号选择各架构最新的 release 包。后台只提供可选更新，用户自行下载并确认安装。设备覆盖率按已登录设备最近上报的版本号和构建号统计，未上报构建号的设备单独列出，不计入分母。

Laravel 调度器每五分钟运行一次 `php artisan sms-forwarder:versions`。未启用 Laravel 调度器的站点可单独定时执行这条命令，启用全站调度后应移除单独任务。首次部署可手动执行一次或在后台刷新版本。旧配置已暂停时先检查监控页，再按需恢复。暂停不影响同步，接口异常时暂不提供更新，成功后自动恢复到原有开关状态。

### FoneBiz 收款回传

先升级 Android 至支持 managed_version 6 的版本，再在「转发规则 → 短信」选择「FoneBiz 收款回传」。在来源清单加入精确发件人，指定同一来源、已授权设备、SIM 卡槽、收款人编号和单个手机签名 Webhook 或 Telegram。每台设备可启用一条，优先匹配并替代该设备的旧 KBL 状态规则。旧客户端遇到本机收款回传配置会暂停转发并要求升级。手机在设置中核对并授权，之后无需逐条确认。变更绑定或接收目标后重新授权。撤销时关闭本机转发或停用此规则并同步，回退版本前先停用新规则。

仅支持 KBL 成功短信格式。回传 JSON 包含 event（transaction_success）、payee（后台绑定编号）、amount（两位小数字符串）、currency（NPR）、time（短信所示当地时间）和 rrn。手机号、备注和原文不进入该回传。Webhooks 应核验设备签名，按 X-LP-Message 去重并核对 RRN。短信无法证明实际收款人或到账结果，换卡需重新核对绑定，记账前应独立核对银行流水。
