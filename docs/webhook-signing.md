> 历史文档。外部直发接口已停用，当前统一加密上报协议见 [README](../README.md)。

# LUCKYPAY 手机直发 Webhook 验签规范 v1

## 接入顺序

1. 备份后台数据库并执行包内迁移 2026_12_25_000013_webhook_key，给 sfs_devices 增加可空公钥列。先迁移再切换代码，否则注册与断开会报错。刷新 Laravel 路由和配置缓存。
2. 管理后台通过环境变量 SMS_FORWARDER_WEBHOOK_LOOKUP_TOKEN 配置至少 32 字节随机值的十六进制编码。将同一令牌安全提供给受信任的业务服务。令牌仅供服务间查询，禁止下发到手机、写入 URL 或记录日志。默认未配置时拒绝查询。一个令牌覆盖本后台，适合同一信任域。
3. 安装 300075 或更高版本。手机自动生成 Android Keystore P-256 密钥，管理员启用后通过加密心跳登记公钥。第一次登记后拒绝直接换钥。密钥丢失时断开重连并重新审批。旧设备需完成首次同步。
4. 在后台发送通道中新建手机执行的 Webhook，填写 HTTPS 地址，设备签名固定开启。保存后重新编辑可查看通道 ID。将通道 ID 固定配置在对应业务接口，按业务限定允许的设备。每个接收方使用独立通道。该格式不使用旧模板、自定义请求头、旧密钥或代理。旧的未签名通道已停用，须重新填写地址并保存。仅关联独立的手机确认转发规则。
5. 在测试环境发送无敏感信息的模拟消息。逐条确认后手机直发，正常时业务端持久化后返回 2xx。测试更改正文、重复投递、禁用设备等情形。回滚时先停用此通道，保留验签，回退代码后才可回滚迁移。切勿为兼容旧版开放免签。

## 验证公钥与授权

业务服务使用预先固定的管理后台 HTTPS 域名。拒绝重定向，验证服务器证书。不得使用入站消息指定的主机、公钥或令牌。

    GET /api/sms-forwarder/v1/webhook-key/{device}/{channel}
    Authorization: Bearer <服务间令牌>
    Accept: application/json

两个路径参数均为小写 UUID。device 是注册设备 UUID，不是界面的 16 位显示码。查询接口仅返回已启用设备和开启签名的有效通道，设备与业务账号的关系、该设备可投递哪些业务事件仍由接收方判定。HTTP 200 返回 device、channel、version、kid、public。public 是标准 Base64 编码的 DER SubjectPublicKeyInfo，kid 是 DER 的小写 SHA-256 十六进制。version 为通道配置 UUID。每次验签重新查询，检查返回值与请求头、预配置通道、设备授权一致，校验公钥曲线和指纹。不得使用过期缓存继续处理。403 表示查询凭据或来源有误，404 表示不可用，超时、429 或 5xx 应暂停业务处理。

## 手机请求

HTTPS POST，Content-Type 为 application/json，字符集 UTF-8。正文只含 message_id、type（sms、notification 或仅用于测试的 test，test 不得触发真实业务）、source、content、received_at（Unix 秒）。保留原始字节，不要先解析再序列化。签名算法为 SHA256withECDSA，签名值 X-LP-Signature 使用标准 Base64 编码 ASN.1 DER 签名。所有必需头只允许出现一次，拒绝空值、格式错误和换行。

签名原文按下列顺序取值，每行用单个 LF 连接，末尾不加换行。前两行为固定字面量，其余取请求头值和原始正文摘要。

    LP-WEBHOOK-1
    POST
    X-LP-Device
    X-LP-Channel
    X-LP-Version
    X-LP-Key
    X-LP-Message
    X-LP-Time
    X-LP-Nonce
    sha256(raw_body) 小写十六进制

Device、Channel、Version、Message、Nonce 为 UUID。Key 是 kid，Time 是十进制 Unix 秒。通道和配置版本标识接收方，URL 不参与签名。接收方务必限制预期通道和设备。验签成功后核对 message_id 与 X-LP-Message 一致。

## 接收端需要实现

- 先限制请求体大小和请求频率，检查时间差不超过 300 秒。验签通过后再次检查时间，按设备和 Nonce 原子占用至少 610 秒，拒绝重放。多实例共享去重存储。
- 使用设备 UUID、通道 UUID、消息 UUID 作为业务唯一键，在数据库事务中写入消息摘要和待处理任务。相同键与相同摘要已成功落库时返回 2xx，不重复执行。相同键不同内容应拒绝并告警。签名只验证设备来源与内容完整性，支付状态需要独立核实。
- 手机对普通网络异常、408 和 5xx 最多额外重试两次，分别等待 1 秒和 2 秒，单次超时 12 秒。每次使用新 Nonce、当前时间和新签名，保留消息 ID 和正文。TLS 校验失败、重定向及其他非 2xx 不重试。没有跨进程持久重试，不承诺必达。
- 离线样例见 webhook-vector.json。body 是解析外层 JSON 后的原始字符串。运行 php tests/webhook-vector.php 进行互操作检查。固定样例的时间已过期，公钥仅供单元测试，线上禁止信任请求携带的公钥。
