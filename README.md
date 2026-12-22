# SmsForwarderService

Laravel 9 / PHP 8.1+ / Dcat Admin 2。独立 Composer 包，不依赖支付模型，不执行订单匹配、入账或回调。

## 安装

在已安装 Dcat 的 Laravel 宿主根目录执行。Composer 直接读取 GitHub 仓库的版本标签，无需复制源码目录或安装全局插件。机器需具备该仓库的读取权限，请通过服务器原有的凭据管理方式提供访问权限。

```sh
composer config repositories.sms-forwarder git https://github.com/chencongbao/SmsForwarderService.git
composer require chencongbao/sms-forwarder-service:1.0.0
php artisan sms-forwarder:install
```

如果宿主已提交 composer.json 和 composer.lock，部署时直接运行 composer install，再执行 php artisan sms-forwarder:install。安装命令可重复执行，只运行包内迁移。生产环境在确认数据库、备份和发布范围后使用 --force。开发仓库 packages/chencongbao/SmsForwarderService 不参与线上版本的加载。后续更新请先发布新标签，再显式更新宿主版本和锁文件。

确保 APP_KEY 固定、数据库已备份、Laravel 调度器每分钟运行。生产安装需要确认。仅迁移包内表，发布配置，不写入角色、权限或菜单表。若宿主启用了配置或路由缓存，按宿主发布流程重建缓存。仅 Dcat 超级管理员可访问。NPR 在开发工具中合并 Chencongbao\SmsForwarderService\Install::helperNodes(1)，其他宿主在超级管理员菜单下合并同样的节点即可，无需分配权限。安装后检查 /admin/sms-forwarder/devices（后台前缀取宿主配置）。

在系统设置填写 API 的 HTTPS 根地址（无路径），或配置 SMS_FORWARDER_URL，默认 APP_URL。反代必须传递正确 host 和协议，宿主 API 白名单需允许该域名。请关闭对这三个 API 的请求体、响应体和认证头记录，不在生产开启调试。手机端填相同域名申请，管理员对照手机输入八位配对码；或后台生成有效期五分钟的单次二维码，手机扫码后确认域名。可关闭公开申请，仅用二维码。

转发规则按来源号码或应用包名逐行精确匹配，默认空。设备配置中启用后，手机同步并确认具体规则，另需开启对应系统权限和客户端转发开关。修改配置会立即使旧授权失效。SIM 页面仅展示卡槽、运营商，不采集卡号和手机号。默认每 15 分钟心跳，Android 省电可能推迟。每 5 分钟执行 sms-forwarder:maintain，默认 45 分钟离线、24 小时清理待审核设备、30 天清理消息和日志。设备撤销后旧密钥失效，已保存历史记录按保留期清理。

## 协议 v1

POST /api/sms-forwarder/v1/{register,heartbeat,message}，application/json，最大 64 KiB。register 提交 id (UUID)、name、secret（手机生成 32 字节随机数的小写十六进制字符串）、可选 token。必须经 HTTPS，禁用重定向。服务端加密保存设备密钥和消息正文。返回 pending 或 active。配对码为 HMAC-SHA256(secret, "pair:"+id) 前八位十六进制大写。

其他请求带 X-Device、X-Time（秒）、X-Nonce（每次新 UUID）、X-Signature。签名为 HMAC-SHA256，以 secret 文本为键，依次用 LF 拼接 POST、完整绝对路径（无域名和查询参数）、id、时间、nonce、原始 body 的 SHA256 小写十六进制，无尾换行。容差 300 秒。heartbeat 携带 accepted 版本（未确认填 0）、battery、network、version、sims，响应含 status、revision、enabled 和 rules。message 携带 message_id（重试不变）、type、source、content、received_at（秒）、revision，可选 title / slot。按设备和消息 UUID 在保留期内去重。示例见 tests/run.php。

事件位于 Chencongbao\\SmsForwarderService\\Events。SmsReceived、NotificationReceived 提供 deviceId、messageId、payload；DeviceOnline、DeviceOffline 提供 deviceId。在事务完成后同步派发。监听失败记录 listener.failed，不自动重放；消费者须独立保证幂等和对账。设备声明的消息不是付款凭证。

## 测试与回退

运行 php tests/run.php，使用临时配置和内存 SQLite，不读取宿主业务库。上线前另行验证 MySQL、权限、HTTPS、调度、设备离线与撤销。出现未授权上报、计数不符或异常流量时先停用入口并撤销绑定。卸载时先备份、停用调度和移除开发工具中的菜单接入，再移除 Composer 依赖并重建缓存。保留数据表和 APP_KEY，迁移 down 会删除全部包数据，不可直接在业务库试跑。
