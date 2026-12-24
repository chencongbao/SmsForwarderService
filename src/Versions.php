<?php

namespace Chencongbao\SmsForwarderService;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

final class Versions
{
    public const DOMAIN = 'https://apps.phelotto.com';
    public const PRODUCT = 'luckypay-forwarder';
    public const PACKAGE = 'com.luckypay.forwarder';
    private const ABI = [1=>'universal',2=>'armeabi-v7a',3=>'arm64-v8a',4=>'x86',5=>'x86_64'];

    private static function fail(string $message): never
    {
        throw ValidationException::withMessages(['versions'=>$message]);
    }

    public static function origins(): array
    {
        $origins = [];
        foreach (config('sms-forwarder.distribution_hosts', ['apps.phelotto.com']) as $host) {
            $host = strtolower(trim($host));
            if (strlen($host) <= 253 && preg_match('/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/D',$host)) {
                $origins[] = 'https://'.$host;
            }
        }
        return array_unique($origins);
    }

    public static function productKey(string $input, string $origin = self::DOMAIN): string
    {
        if (!in_array($origin,self::origins(),true)) self::fail('请先选择已验证的分发域名。');
        if (!preg_match('~^(?:'.preg_quote($origin,'~').'/products/)?([a-zA-Z0-9_-]{1,100})/?(?:\?[^#]*)?$~D',trim($input),$m)) {
            self::fail('请填写产品标识，或使用所选分发域名的分享链接。');
        }
        return $m[1];
    }

    private static function validDownload(array $release): bool
    {
        $origin = 'https://'.($release['download_host'] ?? '');
        return in_array($origin,self::origins(),true)
            && preg_match('/^rel_[a-zA-Z0-9_-]{1,80}$/D',$release['id'] ?? '')
            && ($release['download_url'] ?? null) === $origin.'/d/'.$release['id'];
    }

    public static function catalog(array $response, string $key, string $origin = self::DOMAIN): array
    {
        if (!in_array($origin,self::origins(),true)) self::fail('未授权的分发域名。');
        $product = $response['data']['product'] ?? [];
        if (($response['ok'] ?? false) !== true || ($product['published'] ?? false) !== true ||
            !in_array($key,[$product['id'] ?? null,$product['slug'] ?? null],true)) {
            self::fail('产品不存在或尚未公开。');
        }
        $releases = [];
        foreach ($response['data']['variants'] ?? [] as $variant) {
            if (($variant['platform'] ?? '') !== 'android' || ($variant['identifier'] ?? '') !== self::PACKAGE
                || ($variant['published'] ?? false) !== true) continue;
            foreach ($variant['releases'] ?? [] as $r) {
                $build = $r['build'] ?? null;
                $id = $r['id'] ?? '';
                if (!is_int($build) || !isset(self::ABI[intdiv($build,100000)]) ||
                    !is_string($id) || !preg_match('/^rel_[a-zA-Z0-9_-]{1,80}$/D',$id) ||
                    !is_string($r['version'] ?? null) || trim($r['version']) === '') continue;
                $abi = self::ABI[intdiv($build,100000)];
                $arch = strtolower(trim($variant['arch'] ?? ''));
                if (!in_array($arch,['','all',$abi],true) && !($abi==='arm64-v8a' && $arch==='arm64')) continue;
                $download = $r['actions']['download'] ?? null;
                if ($download !== $origin.'/d/'.$id) self::fail('下载地址与分发域名或版本不匹配，请检查分发平台配置。');
                $releases[$id] = ['download_url'=>$download,'download_host'=>parse_url($origin,PHP_URL_HOST),'id'=>$id,'build'=>$build,'abi'=>$abi,'version'=>mb_substr($r['version'],0,64),
                    'channel'=>mb_substr($r['channel'] ?? '',0,40),'notes'=>mb_substr($r['changelog'] ?? '',0,1024)];
            }
        }
        if (!$releases) self::fail('未找到匹配的 Android 安装包，请核对包名、架构、构建号和发布状态。');
        return ['origin'=>$origin,'key'=>$key,'name'=>mb_substr($product['name'] ?? $key,0,100),'at'=>now()->toDateTimeString(),'releases'=>$releases];
    }

    private static function fetch(string $key, string $origin): array
    {
        try {
            $result = Http::acceptJson()->withoutRedirecting()->connectTimeout(3)->timeout(8)
                ->get($origin.'/api/products/'.$key);
        } catch (\Illuminate\Http\Client\ConnectionException $e) {
            self::fail('分发平台连接失败，请稍后重试。');
        }
        if (!$result->ok()) {
            $reason = match ($result->status()) {
                403 => '分发接口拒绝了后台请求，请检查服务器的域名解析、站点路由和访问策略。',
                404 => '未找到公开产品，请检查产品标识及公开状态。',
                429 => '分发接口请求过于频繁，请稍后重试。',
                default => '请检查分发接口和服务器网络。',
            };
            self::fail('同步失败（HTTP '.$result->status().'）。'.$reason);
        }
        if (!is_array($result->json())) self::fail('分发接口未返回 JSON，请检查后台服务器是否访问了正确的分发站点。');
        return self::catalog($result->json(),$key,$origin);
    }

    public static function save(array $input, int $actor): void
    {
        $a = Hub::validate($input,['action'=>'required|in:sync,publish,pause','revision'=>'required|integer|min:0',
            'origin'=>'sometimes|string|max:261','product'=>'required_if:action,sync|string|max:500','release'=>'required_if:action,publish|string|max:90',
            'scope'=>'required_if:action,publish|in:all,selected','devices'=>'required_if:scope,selected|array|max:100',
            'devices.*'=>'uuid|distinct']);
        $action = $a['action'];
        $origin = $a['origin'] ?? self::DOMAIN;
        $fresh = $action==='sync' ? self::fetch(self::productKey($a['product'],$origin),$origin) : null;
        DB::transaction(function () use ($fresh,$a,$action,$actor) {
            $row = DB::table('sfs_settings')->where('id',1)->lockForUpdate()->first();
            if ((int)$a['revision'] !== (int)$row->version_revision) self::fail('版本配置已变更，请刷新页面。');
            $catalog = json_decode($row->version_catalog ?? 'null',true);
            $changes = ['version_revision'=>$row->version_revision+1];
            if ($action==='sync') {
                $active = json_decode($row->version_offer ?? 'null',true);
                if ($active && ($catalog['key'] !== $fresh['key'] ||
                    ($fresh['releases'][$active['release']['id']] ?? null) !== $active['release'])) {
                    self::fail('当前发布版本已变更或不属于此产品，请先暂停发布。');
                }
                $changes['version_catalog'] = json_encode($fresh,JSON_THROW_ON_ERROR);
            } elseif ($action==='publish') {
                $release = $catalog['releases'][$a['release']] ?? null;
                if (!$release || !self::validDownload($release)) self::fail('请先同步并选择有效版本。');
                $devices = $a['scope']==='selected' ? ($a['devices'] ?? []) : [];
                if ($a['scope']==='selected' && (!$devices || DB::table('sfs_devices')->where('status','active')
                    ->whereIn('id',$devices)->count() !== count($devices))) self::fail('请重新选择有效设备。');
                $changes['version_offer'] = json_encode(['release'=>$release,'devices'=>$devices,
                    'at'=>now()->toDateTimeString()],JSON_THROW_ON_ERROR);
            } else {
                $changes['version_offer'] = null;
            }
            DB::table('sfs_settings')->where('id',1)->update($changes);
            Hub::audit('version.'.$action,null,'admin:'.$actor);
        });
    }

    public static function check(string $device, array $input): array
    {
        $a = Hub::validate($input,['build'=>'required|integer|min:1','package'=>'required|in:'.self::PACKAGE]);
        $offer = json_decode(DB::table('sfs_settings')->where('id',1)->value('version_offer') ?? 'null',true);
        $build = (int)$a['build'];
        if (!$offer || !self::validDownload($offer['release']) || ($offer['devices'] && !in_array($device,$offer['devices'],true))
            || $build >= $offer['release']['build'] || intdiv($build,100000)!==intdiv($offer['release']['build'],100000)) {
            return ['update'=>null];
        }
        return ['update'=>$offer['release']];
    }

    public static function render(): string
    {
        $row = DB::table('sfs_settings')->where('id',1)->first();
        $catalog = json_decode($row->version_catalog ?? 'null',true);
        $offer = json_decode($row->version_offer ?? 'null',true);
        $devices = DB::table('sfs_devices')->where('status','active')
            ->select('id','name','owner_name','version','fingerprint','status','online','last_seen')
            ->selectRaw('CASE WHEN secret IS NULL AND installation_hash IS NOT NULL THEN 1 ELSE 0 END AS signed_out')
            ->orderBy('name')->orderByDesc('last_seen')->get();
        $origins = self::origins();
        return view('sfs::versions',compact('row','catalog','offer','devices','origins'))->render();
    }
}
