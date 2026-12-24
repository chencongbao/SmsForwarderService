<?php

namespace Chencongbao\SmsForwarderService;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

final class Versions
{
    public const DOMAIN = 'https://app.phelotto.com';
    public const PACKAGE = 'com.luckypay.forwarder';
    private const ABI = [1=>'universal',2=>'armeabi-v7a',3=>'arm64-v8a',4=>'x86',5=>'x86_64'];

    private static function fail(string $message): never
    {
        throw ValidationException::withMessages(['versions'=>$message]);
    }

    public static function productKey(string $input): string
    {
        if (!preg_match('~^(?:https://app\.phelotto\.com/products/)?([a-zA-Z0-9_-]{1,100})/?(?:\?[^#]*)?$~D',trim($input),$m)) {
            self::fail('请填写产品标识或 app.phelotto.com 的产品分享链接。');
        }
        return $m[1];
    }

    public static function catalog(array $response, string $key): array
    {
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
                $releases[$id] = ['id'=>$id,'build'=>$build,'abi'=>$abi,'version'=>mb_substr($r['version'],0,64),
                    'channel'=>mb_substr($r['channel'] ?? '',0,40),'notes'=>mb_substr($r['changelog'] ?? '',0,1024)];
            }
        }
        if (!$releases) self::fail('未找到匹配的 Android 安装包，请核对包名、架构、构建号和发布状态。');
        return ['key'=>$key,'name'=>mb_substr($product['name'] ?? $key,0,100),'at'=>now()->toDateTimeString(),'releases'=>$releases];
    }

    private static function fetch(string $key): array
    {
        try {
            $result = Http::acceptJson()->withoutRedirecting()->connectTimeout(3)->timeout(8)
                ->get(self::DOMAIN.'/api/products/'.$key);
        } catch (\Illuminate\Http\Client\ConnectionException $e) {
            self::fail('分发平台连接失败，请稍后重试。');
        }
        if (!$result->ok() || !is_array($result->json())) self::fail('无法读取产品，请核对标识和公开状态。');
        return self::catalog($result->json(),$key);
    }

    public static function save(array $input, int $actor): void
    {
        $a = Hub::validate($input,['action'=>'required|in:sync,publish,pause','revision'=>'required|integer|min:0',
            'product'=>'required_if:action,sync|string|max:500','release'=>'required_if:action,publish|string|max:90',
            'scope'=>'required_if:action,publish|in:all,selected','devices'=>'required_if:scope,selected|array|max:100',
            'devices.*'=>'uuid|distinct']);
        $action = $a['action'];
        $fresh = $action==='sync' ? self::fetch(self::productKey($a['product'])) : null;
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
                if (!$release) self::fail('请先同步并选择有效版本。');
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
        if (!$offer || ($offer['devices'] && !in_array($device,$offer['devices'],true))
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
        $devices = DB::table('sfs_devices')->where('status','active')->orderBy('name')->get(['id','name','owner_name','version']);
        return view('sfs::versions',compact('row','catalog','offer','devices'))->render();
    }
}
