<?php

namespace Chencongbao\SmsForwarderService;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

final class Versions
{
    private const ABI = [1=>'universal',2=>'armeabi-v7a',3=>'arm64-v8a',4=>'x86',5=>'x86_64'];

    public static function domain(): string
    {
        return self::origins()[0] ?? '';
    }

    public static function product(): string
    {
        return (string) config('sms-forwarder.product', '');
    }

    public static function package(): string
    {
        return (string) config('sms-forwarder.package', '');
    }

    private static function fail(string $message): never
    {
        throw ValidationException::withMessages(['versions'=>$message]);
    }

    public static function origins(): array
    {
        $origins = [];
        foreach (config('sms-forwarder.distribution_hosts', []) as $host) {
            $host = strtolower(trim($host));
            if (strlen($host) <= 253 && preg_match('/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/D',$host)) {
                $origins[] = 'https://'.$host;
            }
        }
        return array_unique($origins);
    }

    public static function productKey(string $input, ?string $origin = null): string
    {
        $origin ??= self::domain();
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

    public static function catalog(array $response, string $key, ?string $origin = null): array
    {
        $origin ??= self::domain();
        if (!in_array($origin,self::origins(),true)) self::fail('未授权的分发域名。');
        $product = $response['data']['product'] ?? [];
        if (($response['ok'] ?? false) !== true || ($product['published'] ?? false) !== true ||
            !in_array($key,[$product['id'] ?? null,$product['slug'] ?? null],true)) {
            self::fail('产品不存在或尚未公开。');
        }
        $package = self::package();
        if ($package === '') self::fail('请先配置 Android 应用包名。');
        $matched = false;
        $releases = [];
        foreach ($response['data']['variants'] ?? [] as $variant) {
            if (($variant['platform'] ?? '') !== 'android' || ($variant['identifier'] ?? '') !== $package
                || ($variant['published'] ?? false) !== true) continue;
            $matched = true;
            foreach ($variant['releases'] ?? [] as $r) {
                if (($r['channel'] ?? '') !== 'release' || ($r['published'] ?? true) !== true) continue;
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
        if (!$matched) self::fail('该产品没有与当前包名匹配的公开 Android 应用。');
        $latest = [];
        foreach ($releases as $release) {
            $abi = $release['abi'];
            if ($release['build'] > ($latest[$abi]['build'] ?? 0)) $latest[$abi] = $release;
        }
        return ['origin'=>$origin,'key'=>$key,'name'=>mb_substr($product['name'] ?? $key,0,100),'at'=>now()->toDateTimeString(),'latest'=>$latest];
    }

    private static function fetch(string $key, string $origin): array
    {
        try {
            $result = Http::acceptJson()->withHeaders(['Cache-Control'=>'no-cache'])->withoutRedirecting()->connectTimeout(3)->timeout(8)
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

    private static function settings(object $row): array
    {
        $catalog = json_decode($row->version_catalog ?? 'null', true) ?: [];
        // Preserve an existing pause when migrating away from manual offers.
        $catalog['paused'] ??= !empty($catalog) && !$row->version_offer;
        $catalog['origin'] ??= self::domain();
        $catalog['key'] ??= self::product();
        // A formerly pinned catalog is incomplete. Wait for a fresh product sync.
        if (!empty($catalog['download_url'])) unset($catalog['latest']);
        unset($catalog['download_url']);
        return $catalog;
    }

    public static function openPage(): string
    {
        // 保存地址时已同步，表单提交后的跳转不重复请求分发平台。
        if (!session('sf_version_saved') && !session('sf_version_error')) {
            $row = DB::table('sfs_settings')->where('id', 1)->first();
            if ($row) self::refresh($row);
        }
        return self::render();
    }

    private static function refresh(object $row): void
    {
        $old = self::settings($row);
        if ($old['key'] === '') return;
        $origin = $old['origin'];
        try {
            $fresh = self::fetch(self::productKey($old['key'], $origin), $origin);
        } catch (ValidationException $e) {
            $fresh = $old;
            $fresh['error'] = $e->validator->errors()->first();
        }
        $fresh['attempt'] = now()->toDateTimeString();
        $fresh['paused'] = $old['paused'];
        self::store($row, $fresh, 'sync', null);
    }

    private static function store(object $row, array $catalog, string $action, ?int $actor): void
    {
        DB::transaction(function () use ($row,$catalog,$action,$actor) {
            $query = DB::table('sfs_settings')->where('id',1);
            $current = $query->lockForUpdate()->first();
            if ($current->version_revision != $row->version_revision || $current->version_catalog !== $row->version_catalog) {
                if ($actor === null) return;
                self::fail('配置已变化，请刷新后重试。');
            }
            $query->update([
                'version_catalog'=>json_encode($catalog,JSON_THROW_ON_ERROR),
                'version_offer'=>null,
                'version_revision'=>$row->version_revision + ($actor === null ? 0 : 1),
            ]);
            if ($actor !== null) Hub::audit('version.'.$action,null,'admin:'.$actor);
        });
    }

    public static function save(array $input, int $actor): void
    {
        $a = Hub::validate($input, ['action'=>'required|in:sync,pause,resume','revision'=>'required|integer|min:0',
            'product_url'=>'required_if:action,sync|string|max:350']);
        $row = DB::table('sfs_settings')->where('id',1)->first();
        if ($row->version_revision != $a['revision']) self::fail('版本配置已变更，请刷新页面。');
        $catalog = self::settings($row);
        if ($a['action'] === 'sync') {
            $url = trim($a['product_url']);
            if (!preg_match('~^(https://[a-z0-9.-]+)/products/([a-zA-Z0-9_-]{1,100})/?$~D', $url, $matches)) {
                self::fail('请填写完整的 HTTPS 产品页地址，包含 /products/ 和产品标识。');
            }
            if (!self::origins()) self::fail('请先在服务端配置可信分发域名。');
            if (!in_array($matches[1], self::origins(), true)) {
                self::fail('该域名不在可信分发域名列表中。');
            }
            $fresh = self::fetch($matches[2], $matches[1]);
            $fresh['attempt'] = $fresh['at'];
            $fresh['paused'] = $catalog['paused'];
            self::store($row, $fresh, 'sync', $actor);
            return;
        }
        $catalog['paused'] = $a['action'] === 'pause';
        self::store($row,$catalog,$a['action'],$actor);
    }

    public static function check(string $device, array $input): array
    {
        $a = Hub::validate($input,['build'=>'required|integer|min:1','package'=>'required|in:'.self::package(),
            'manual'=>'sometimes|boolean']);
        $row = DB::table('sfs_settings')->where('id',1)->first();
        $catalog = self::settings($row);
        // 启动和手动检查都读取实时版本，不依赖管理员打开页面。
        if (!$catalog['paused']) {
            $origin = $catalog['origin'];
            $key = $catalog['key'];
            if ($key === '') return ['update'=>null];
            try {
                $fresh = self::fetch(self::productKey($key, $origin), $origin);
            } catch (ValidationException $e) {
                // A failed live check must not look like "already up to date".
                abort(503);
            }
            $fresh['attempt'] = now()->toDateTimeString();
            $fresh['paused'] = false;
            self::store($row, $fresh, 'sync', null);
            // Respect a concurrent admin pause or distribution host change.
            $catalog = self::settings(DB::table('sfs_settings')->where('id',1)->first());
            abort_if($catalog['origin'] !== $origin || $catalog['key'] !== $key, 503);
        }
        $build = (int)$a['build'];
        $abi = self::ABI[intdiv($build,100000)] ?? '';
        $release = $catalog['latest'][$abi] ?? null;
        if ($catalog['paused'] || isset($catalog['error']) || !$release || !self::validDownload($release)
            || $release['channel'] !== 'release' || $build >= $release['build']
            || intdiv($build,100000)!==intdiv($release['build'],100000)) return ['update'=>null];
        return ['update'=>$release];
    }

    public static function label(?string $version, ?int $build = null): string
    {
        $name = preg_replace('/-managed[0-9]+$/D', '', trim($version ?? ''));
        if (preg_match('/^(.+) \(([1-9][0-9]{0,9})\)$/D', $name, $parts)) {
            $name = $parts[1];
            $build ??= (int)$parts[2];
        }
        $name = preg_replace('/^(\d+\.\d+\.\d+)\.\d{6}$/D', '$1', $name);
        if ($name === '') return '版本未上报';
        return $name.($build ? " ($build)" : '（构建号未上报）');
    }

    public static function render(): string
    {
        $row = DB::table('sfs_settings')->where('id',1)->first();
        $catalog = self::settings($row);
        $address = $catalog['key'] !== '' && $catalog['origin'] !== ''
            ? $catalog['origin'].'/products/'.$catalog['key'] : '';
        $counts = [];
        $unknown = 0;
        foreach ($catalog['latest'] ?? [] as $abi=>$release) {
            $catalog['latest'][$abi]['label'] = self::label($release['version'], $release['build']);
        }
        $devices = DB::table('sfs_devices')->where('status','active')
            ->whereNotNull('secret')->selectRaw('version, count(*) as total')->groupBy('version')->get();
        foreach ($devices as $device) {
            $version = self::label($device->version);
            if (!preg_match('/ \([1-9][0-9]{0,9}\)$/D', $version)) $unknown += $device->total;
            $counts[$version] = ($counts[$version] ?? 0) + $device->total;
        }
        arsort($counts);
        return view('sfs::versions',compact('row','catalog','counts','unknown','address'))->render();
    }
}
