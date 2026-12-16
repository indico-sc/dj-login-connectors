<?php
/** One-use primary authentication tickets. No passwords or tokens are persisted. */
namespace DJCatalogSSO;

interface Store {
    public function fetch(string $id): ?array;
    public function add(string $id, int $expires, string $body): bool;
    public function replace(string $id, string $expected, int $expires, string $body): bool;
    public function remove(string $id, string $expected): bool;
    public function purge(int $before): void;
}
final class Refused extends \RuntimeException {}
final class Protocol {
    public const FORMAT = 'dj-catalogue-cms-sso/1';
    public const TTL = 60;
    public function __construct(private Store $store, private string $audience, private string $instance) {
        if (!preg_match('/^[a-f0-9]{32}$/D', $instance) || !str_starts_with($audience, 'https://') || preg_match('/[\x00-\x20\x7f]/',$audience)) {
            throw new Refused('CMS_INSTANCE_UNQUALIFIED');
        }
        self::origin($audience);$parts=parse_url($audience);
        if (isset($parts['query']) || isset($parts['fragment']) || !str_ends_with($parts['path']??'', '/') || array_intersect(['.','..'],explode('/',rawurldecode($parts['path']??'')))) throw new Refused('CMS_INSTANCE_UNQUALIFIED');
    }
    public static function random(): string { return rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '='); }
    public static function validToken(string $value): bool { return (bool) preg_match('/^[A-Za-z0-9_-]{43}$/D', $value); }
    public function capabilities(string $cms, string $entry): array {
        return ['format'=>self::FORMAT,'connector_version'=>'0.1.4','cms'=>$cms,'instance_id'=>$this->instance,'audience'=>$this->audience,
            'entry'=>$entry,'ttl'=>self::TTL,'mfa'=>'native','password_storage'=>false];
    }
    public function permitIssue(string $client, string $username, int $now): bool {
        $this->store->purge($now);
        return $this->rate('ip:'.$client, 30, $now) && $this->rate('user:'.$username, 10, $now);
    }
    private function rate(string $bucket, int $max, int $now): bool {
        $id=hash('sha256','rate|'.$this->instance.'|'.intdiv($now,60).'|'.$bucket);
        for ($try=0;$try<4;$try++) {
            $row=$this->store->fetch($id);
            if ($row===null) {
                if ($this->store->add($id,$now+120,json_encode(['kind'=>'rate','count'=>1],JSON_THROW_ON_ERROR))) return true;
                continue;
            }
            $old=json_decode($row['body'],true,16,JSON_THROW_ON_ERROR);
            if (($old['kind']??null)!=='rate' || !is_int($old['count']??null) || $old['count'] >= $max) return false;
            $new=json_encode(['kind'=>'rate','count'=>$old['count']+1],JSON_THROW_ON_ERROR);
            if ($this->store->replace($id,$row['body'],(int)$row['expires'],$new)) return true;
        }
        return false;
    }
    public function issue(int $uid, string $version, string $clientNonce, string $requestedLogin, int $now): array {
        if ($uid<1 || !preg_match('/^[a-f0-9]{64}$/D',$version) || !preg_match('/^[a-f0-9]{32}$/D',$clientNonce)) throw new Refused('CMS_ISSUE_INPUT_REFUSED');
        $ticket=self::random();
        $record=['kind'=>'ticket','uid'=>$uid,'version'=>$version,'aud'=>hash('sha256',$this->audience),
            'instance'=>$this->instance,'exp'=>$now+self::TTL];
        if (!$this->store->add(hash('sha256',$ticket),$record['exp'],json_encode($record,JSON_THROW_ON_ERROR))) throw new Refused('CMS_TICKET_NOT_CREATED');
        return ['format'=>self::FORMAT,'ticket'=>$ticket,'expires_in'=>self::TTL,'instance_id'=>$this->instance,
            'audience'=>$this->audience,'client_nonce'=>$clientNonce,'issued_for'=>$requestedLogin,'primary_only'=>true];
    }
    public function redeem(string $ticket, callable $currentVersion, int $now): int {
        if (!self::validToken($ticket)) throw new Refused('CMS_TICKET_REFUSED');
        $id=hash('sha256',$ticket);$row=$this->store->fetch($id);
        if ($row===null) throw new Refused('CMS_TICKET_REFUSED');
        $data=json_decode($row['body'],true,16,JSON_THROW_ON_ERROR);
        if (($data['kind']??null)!=='ticket' || !is_int($data['uid']??null) || $data['uid']<1 ||
            !is_int($data['exp']??null) || $data['exp']<=(int)$now || $data['exp']!==(int)$row['expires'] ||
            !hash_equals($this->instance,$data['instance']??'') || !hash_equals(hash('sha256',$this->audience),$data['aud']??'') ||
            !hash_equals($data['version']??'',(string)$currentVersion($data['uid']))) throw new Refused('CMS_TICKET_REFUSED');
        if (!$this->store->remove($id,$row['body'])) throw new Refused('CMS_TICKET_REFUSED');
        return $data['uid'];
    }
    public function cookieName(): string { return '__Host-djc-sso-'.substr($this->instance,0,12); }
    public static function origin(string $url): string {
        $u=parse_url($url);
        if (!$u || ($u['scheme']??'')!=='https' || empty($u['host']) || isset($u['user']) || isset($u['pass'])) throw new Refused('CMS_ORIGIN_REFUSED');
        return 'https://'.strtolower($u['host']).(isset($u['port'])&&$u['port']!==443?':'.$u['port']:'');
    }
    public function checkPost(string $origin, string $cookie, string $nonce): void {
        if (!hash_equals(self::origin($this->audience),$origin) || !self::validToken($cookie) || !hash_equals($cookie,$nonce)) throw new Refused('CMS_BROWSER_POST_REFUSED');
    }
    public static function baseEntry(string $entry, string $rawQuery): string {
        self::origin($entry);
        $parts=[];
        foreach (explode('&',$rawQuery) as $part) {
            if ($part==='') continue;
            $key=strtolower(rawurldecode(explode('=',$part,2)[0]));
            if (in_array($key,['djc_sso','djc_ticket','djc_nonce','return','redirect_to','option','task','action','view','reauth','interim-login','loggedout','testcookie'],true)) continue;
            if (str_starts_with($key,'djc_')) continue;
            $parts[]=$part;
        }
        return explode('?',explode('#',$entry,2)[0],2)[0].($parts?'?'.implode('&',$parts):'');
    }
    public static function withAction(string $base, string $action): string {
        return $base.(str_contains($base,'?')?'&':'?').'djc_sso='.rawurlencode($action);
    }
    public static function bootstrap(string $action, string $nonce, string $scriptNonce, ?string $redirectTo=null): string {
        $e=static fn($s)=>htmlspecialchars($s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
        $redirectField='';
        if ($redirectTo!==null) {
            if (self::origin($redirectTo)!==self::origin($action) || preg_match('/[\x00-\x20\x7f]/',$redirectTo) || isset(parse_url($redirectTo)['fragment'])) throw new Refused('CMS_LOGIN_TARGET_REFUSED');
            $redirectField='<input type="hidden" name="redirect_to" value="'.$e($redirectTo).'">';
        }
        return '<!doctype html><meta charset="utf-8"><title>Logowanie z Katalogu</title><p>Otwieranie sesji…</p>'.
            '<form id="djc" method="post" action="'.$e($action).'"><input type="hidden" name="djc_ticket"><input type="hidden" name="djc_nonce" value="'.$e($nonce).'">'.$redirectField.'</form>'.
            '<script nonce="'.$e($scriptNonce).'">const m=/^#djc_ticket=([A-Za-z0-9_-]{43})$/.exec(location.hash);history.replaceState(null,"",location.pathname+location.search);if(m){const f=document.getElementById("djc");f.elements.djc_ticket.value=m[1];f.submit();}else{document.querySelector("p").textContent="Wejście wygasło lub jest nieprawidłowe.";}</script>';
    }
    public static function headerValues(string $nonce=''): array {
        return ['Cache-Control'=>'no-store, private','Pragma'=>'no-cache',
            'Referrer-Policy'=>$nonce!==''?'strict-origin':'no-referrer',
            'X-Content-Type-Options'=>'nosniff','X-Frame-Options'=>'DENY',
            'Content-Security-Policy'=>"default-src 'none'; script-src 'nonce-".$nonce."'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'"];
    }
    public static function headers(string $nonce=''): void {
        foreach (self::headerValues($nonce) as $name=>$value) header($name.': '.$value);
    }
    public static function input(string $raw): array {
        if (strlen($raw)>16384) throw new Refused('CMS_REQUEST_LIMIT');
        $v=json_decode($raw,true,16,JSON_THROW_ON_ERROR);
        if (!is_array($v) || array_diff(array_keys($v),['username','password','client_nonce','instance_id','audience']) ||
            array_diff(['username','password','client_nonce','instance_id','audience'],array_keys($v)) ||
            count(array_filter($v,'is_string'))!==5 || $v['username']==='' || $v['password']==='' || strlen($v['username'])>1024 || strlen($v['password'])>8192) throw new Refused('CMS_REQUEST_REFUSED');
        return $v;
    }
    public function checkIssue(array $data): void {
        if (!hash_equals($this->instance,$data['instance_id']) || !hash_equals($this->audience,$data['audience'])) throw new Refused('CMS_INSTANCE_CHANGED');
    }
}
