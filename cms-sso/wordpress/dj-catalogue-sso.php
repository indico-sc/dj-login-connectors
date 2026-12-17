<?php
/**
 * Plugin Name: DJ Catalogue — One-time Login
 * Description: One-use entry for existing accounts through the private DJ Catalogue client.
 * Version: 0.1.8
 * Requires PHP: 8.1
 * License: GPL-2.0-or-later
 */
if (!defined('ABSPATH')) exit;
require_once __DIR__.'/Protocol.php';

final class DJCWordPressStore implements \DJCatalogSSO\Store {
    private string $table;
    public function __construct(private \wpdb $db) {
        $this->table=$db->prefix.'dj_catalog_sso';
        if (!preg_match('/^[A-Za-z0-9_]+$/D',$this->table)) throw new \DJCatalogSSO\Refused('CMS_STORE_UNQUALIFIED');
    }
    private function query(string $sql, array $values=[]): mixed {
        $before=$this->db->suppress_errors(true);
        try { $result=$this->db->query($values?$this->db->prepare($sql,...$values):$sql);if ($result===false) throw new \DJCatalogSSO\Refused('CMS_STORE_UNAVAILABLE');return $result; }
        finally { $this->db->suppress_errors($before); }
    }
    public function install(): void {
        $sql="CREATE TABLE IF NOT EXISTS `{$this->table}` (id char(64) NOT NULL, expires bigint NOT NULL, body text NOT NULL, PRIMARY KEY (id), KEY expires_idx (expires)) ".$this->db->get_charset_collate();
        if ($this->query($sql)===false) throw new \DJCatalogSSO\Refused('CMS_STORE_UNAVAILABLE');
    }
    public function fetch(string $id): ?array {
        $before=$this->db->suppress_errors(true);
        try {
            $row=$this->db->get_row($this->db->prepare("SELECT expires,body FROM `{$this->table}` WHERE id=%s",$id),ARRAY_A);
            if ($this->db->last_error) throw new \DJCatalogSSO\Refused('CMS_STORE_UNAVAILABLE');
            return $row?['expires'=>(int)$row['expires'],'body'=>$row['body']]:null;
        } finally { $this->db->suppress_errors($before); }
    }
    public function add(string $id,int $expires,string $body):bool { return $this->query("INSERT IGNORE INTO `{$this->table}` (id,expires,body) VALUES (%s,%d,%s)",[$id,$expires,$body])===1; }
    public function replace(string $id,string $expected,int $expires,string $body):bool { return $this->query("UPDATE `{$this->table}` SET expires=%d,body=%s WHERE id=%s AND BINARY body=BINARY %s",[$expires,$body,$id,$expected])===1; }
    public function remove(string $id,string $expected):bool { return $this->query("DELETE FROM `{$this->table}` WHERE id=%s AND BINARY body=BINARY %s",[$id,$expected])===1; }
    public function purge(int $before):void { $this->query("DELETE FROM `{$this->table}` WHERE expires<%d",[$before]); }
}
function djc_wp_protocol(): \DJCatalogSSO\Protocol {
    global $wpdb;
    if (!is_ssl() || is_multisite()) throw new \DJCatalogSSO\Refused('CMS_TLS_OR_INSTALLATION_UNQUALIFIED');
    $instance=get_option('dj_catalog_sso_instance','');
    return new \DJCatalogSSO\Protocol(new DJCWordPressStore($wpdb),rtrim(site_url('/'),'/').'/',(string)$instance);
}
function djc_wp_entry():string {
    $entry=explode('?',explode('#',wp_login_url(),2)[0],2)[0];
    if (\DJCatalogSSO\Protocol::origin($entry)!==\DJCatalogSSO\Protocol::origin(site_url('/'))) throw new \DJCatalogSSO\Refused('CMS_LOGIN_ORIGIN_REFUSED');
    return $entry;
}
function djc_wp_landing():string {
    $landing=\DJCatalogSSO\Protocol::baseEntry(admin_url(),$_SERVER['QUERY_STRING']??'');
    $root=site_url('/');
    if (\DJCatalogSSO\Protocol::origin($landing)!==\DJCatalogSSO\Protocol::origin($root) || parse_url($landing,PHP_URL_PATH)!==rtrim((string)parse_url($root,PHP_URL_PATH),'/').'/wp-admin/') throw new \DJCatalogSSO\Refused('CMS_LOGIN_TARGET_REFUSED');
    return $landing;
}
function djc_wp_version(int $id):string {
    $u=get_user_by('id',$id);
    if (!$u || !user_can($u,'read') || !empty($u->spam) || !empty($u->deleted)) return '';
    return hash_hmac('sha256',$id.'|'.$u->user_pass,wp_salt('auth'));
}
function djc_wp_json(array $data,int $status=200):never {
    \DJCatalogSSO\Protocol::headers();header('Content-Type: application/json; charset=utf-8');http_response_code($status);
    echo json_encode($data,JSON_THROW_ON_ERROR);exit;
}
register_activation_hook(__FILE__,function():void {
    global $wpdb;
    if (is_multisite()) throw new \RuntimeException('DJC SSO requires a qualified single-site installation.');
    (new DJCWordPressStore($wpdb))->install();
    add_option('dj_catalog_sso_instance',bin2hex(random_bytes(16)),'','no');
});
function djc_wp_failure(\Throwable $failure,string $phase,string $nativeCode=''):array {
    $reasons=['CMS_BROWSER_POST_REFUSED','CMS_TICKET_REFUSED','CMS_LOGIN_TARGET_REFUSED','CMS_ACCOUNT_REFUSED','CMS_NATIVE_LOGIN_REFUSED','CMS_STORE_UNAVAILABLE','CMS_REQUEST_REFUSED','CMS_PREFETCH_REFUSED','CMS_TLS_OR_INSTALLATION_UNQUALIFIED','CMS_ORIGIN_REFUSED','CMS_INSTANCE_UNQUALIFIED'];
    $reason=$failure instanceof \DJCatalogSSO\Refused && in_array($failure->getMessage(),$reasons,true)?$failure->getMessage():'CMS_UNCLASSIFIED_FAILURE';
    $phases=['configuration','issue','bootstrap','browser_post','ticket','native_login','redirect'];
    $codes=['invalid_username','incorrect_password','authentication_failed','invalid_email','rsf_backend_password','djc_account_mismatch','empty_username','empty_password','djc_rehash_profile_unqualified','djc_verifier_order_unqualified'];
    return ['format'=>\DJCatalogSSO\Protocol::FORMAT,'error'=>'CMS_SSO_REFUSED','phase'=>in_array($phase,$phases,true)?$phase:'unclassified','reason'=>$reason,'native_error_code'=>in_array($nativeCode,$codes,true)?$nativeCode:'unclassified'];
}
/** Request-scoped proof, after atomic ticket consumption.
 * No password storage, SQL interception, direct cookie issuance or native-hook removal.
 * Unknown/legacy rehash profiles fail before signon instead of blocking DB writes.
 */
function djc_wp_native_signon(WP_User $user) {
    global $wp_filter;
    $uid=(int)$user->ID;
    if ($uid<1 || !user_can($user,'read') || !empty($user->spam) || !empty($user->deleted)) return new WP_Error('djc_account_mismatch','SSO account mismatch.');
    // Core 6.8+ native format only. Never let a one-time proof become a new password.
    if (!function_exists('wp_password_needs_rehash') || !str_starts_with($user->user_pass,'$wp$2y$') || wp_password_needs_rehash($user->user_pass,$uid)) return new WP_Error('djc_rehash_profile_unqualified','SSO hash profile is unqualified.');
    foreach (['password_needs_rehash','wp_hash_password_algorithm','wp_hash_password_options'] as $hook) if (has_filter($hook)!==false) return new WP_Error('djc_rehash_profile_unqualified','SSO hash profile is unqualified.');
    // Our verifier must run before third-party password checks, which may still refuse.
    if (!empty($wp_filter['check_password']->callbacks[PHP_INT_MIN])) return new WP_Error('djc_verifier_order_unqualified','SSO verifier order is unqualified.');
    $fresh=get_user_by('id',$uid);
    if (!$fresh || !hash_equals($fresh->user_pass,$user->user_pass)) return new WP_Error('djc_account_mismatch','SSO account mismatch.');
    $proof=bin2hex(random_bytes(32));$hash=$user->user_pass;$active=true;
    $verify=static function($checked,$password,$stored,$id) use (&$active,&$proof,$hash,$uid) {
        if (!$active || !is_string($password) || !is_string($stored) || (string)$id!==(string)$uid || !hash_equals($hash,$stored) || !hash_equals($proof,$password)) return $checked;
        return true;
    };
    $bound=static fn($candidate)=>is_wp_error($candidate)?$candidate:(($candidate instanceof WP_User && (int)$candidate->ID===$uid)?$candidate:new WP_Error('djc_account_mismatch','SSO account mismatch.'));
    add_filter('check_password',$verify,PHP_INT_MIN,4);
    add_filter('authenticate',$bound,PHP_INT_MAX,1);
    try { return wp_signon(['user_login'=>$user->user_login,'user_password'=>$proof,'remember'=>false],true); }
    finally {
        $active=false;$proof='';
        remove_filter('check_password',$verify,PHP_INT_MIN);
        remove_filter('authenticate',$bound,PHP_INT_MAX);
    }
}

// Passive diagnostic for this connector's requests: never change redirects.
function djc_wp_redirect_source(array $trace):string {
    foreach ($trace as $frame) {
        $function=$frame['function']??'';$class=$frame['class']??'';
        if (is_string($function) && preg_match('/^wpum_[A-Za-z0-9_]{1,120}$/D',$function)) return $function;
        if (is_string($class) && preg_match('/^(?:RSFirewall_|WPUM_)[A-Za-z0-9_]{1,120}$/D',$class) && is_string($function) && preg_match('/^[A-Za-z0-9_]{1,100}$/D',$function)) return $class.'::'.$function;
    }
    foreach ($trace as $frame) if (($frame['function']??'')==='wp_signon') return 'native_login_hook';
    return 'unclassified';
}
add_filter('wp_redirect',static function($location,$status) {
    if (in_array($_GET['djc_sso']??'',['issue','redeem'],true) && !headers_sent()) header('X-DJ-SSO-Redirect-Source: '.djc_wp_redirect_source(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS,16)));
    return $location;
},PHP_INT_MIN,2);
// Metadata only, including discovery from a saved /wp-admin/ entry.
add_action('init',function():void {
    if (($_GET['djc_sso']??'')!=='capabilities') return;
    try { djc_wp_json(djc_wp_protocol()->capabilities('wordpress',djc_wp_entry())); }
    catch (\Throwable) { djc_wp_json(['format'=>\DJCatalogSSO\Protocol::FORMAT,'error'=>'CMS_ISSUER_UNAVAILABLE'],503); }
},PHP_INT_MAX);
// Run after ordinary login-page protection callbacks. No special case disables MFA.
add_action('login_init',function():void {
    $action=$_GET['djc_sso']??'';
    if (!in_array($action,['issue','redeem'],true)) return;
    $phase='configuration';$nativeCode='';
    try {
        $p=djc_wp_protocol();$method=$_SERVER['REQUEST_METHOD']??'GET';
        if ($action==='issue') {
            $phase='issue';
            if ($method!=='POST' || ($_SERVER['HTTP_X_DJ_CATALOG_SSO']??'')!=='1' || !str_starts_with(strtolower($_SERVER['CONTENT_TYPE']??''),'application/json')) throw new \DJCatalogSSO\Refused('CMS_REQUEST_REFUSED');
            if (!empty($_SERVER['HTTP_ORIGIN']) && $_SERVER['HTTP_ORIGIN']!==\DJCatalogSSO\Protocol::origin(site_url('/'))) throw new \DJCatalogSSO\Refused('CMS_ORIGIN_REFUSED');
            $data=\DJCatalogSSO\Protocol::input((string)file_get_contents('php://input',false,null,0,16385));$p->checkIssue($data);
            if (!$p->permitIssue((string)($_SERVER['REMOTE_ADDR']??''),$data['username'],time())) { header('Retry-After: 60');djc_wp_json(['error'=>'CMS_RATE_LIMITED'],429); }
            $requested=$data['username'];$login=$data['username'];$password=$data['password'];
            do_action_ref_array('wp_authenticate',[&$login,&$password]);
            $user=wp_authenticate($login,$password);$password=null;$data['password']='';
            if (is_wp_error($user) || !($user instanceof WP_User) || !user_can($user,'read')) djc_wp_json(['error'=>'CMS_AUTHENTICATION_REFUSED'],401);
            $result=$p->issue((int)$user->ID,djc_wp_version((int)$user->ID),$data['client_nonce'],$requested,time());
            djc_wp_json($result);
        }
        if ($method==='GET') {
            $phase='bootstrap';
            if (str_contains(strtolower($_SERVER['HTTP_SEC_PURPOSE']??$_SERVER['HTTP_PURPOSE']??''),'prefetch')) throw new \DJCatalogSSO\Refused('CMS_PREFETCH_REFUSED');
            $nonce=\DJCatalogSSO\Protocol::random();$script=\DJCatalogSSO\Protocol::random();
            $base=\DJCatalogSSO\Protocol::baseEntry(djc_wp_entry(),$_SERVER['QUERY_STRING']??'');
            setcookie($p->cookieName(),$nonce,['expires'=>time()+90,'path'=>'/','secure'=>true,'httponly'=>true,'samesite'=>'Strict']);
            \DJCatalogSSO\Protocol::headers($script);header('Content-Type: text/html; charset=utf-8');
            echo \DJCatalogSSO\Protocol::bootstrap(\DJCatalogSSO\Protocol::withAction($base,'redeem'),$nonce,$script,djc_wp_landing());exit;
        }
        if ($method!=='POST') throw new \DJCatalogSSO\Refused('CMS_BROWSER_POST_REFUSED');
        $phase='browser_post';$p->checkPost((string)($_SERVER['HTTP_ORIGIN']??''),(string)($_COOKIE[$p->cookieName()]??''),(string)($_POST['djc_nonce']??''));
        // Native login hooks receive the same bounded destination as the
        // ordinary WordPress form. Do not override any hook or MFA decision.
        $landing=djc_wp_landing();
        if (isset($_POST['redirect_to']) && (!is_string($_POST['redirect_to']) || !hash_equals($landing,$_POST['redirect_to']))) throw new \DJCatalogSSO\Refused('CMS_LOGIN_TARGET_REFUSED');
        $_POST['redirect_to']=$landing;$_REQUEST['redirect_to']=$landing;
        $phase='ticket';$uid=$p->redeem((string)($_POST['djc_ticket']??''),'djc_wp_version',time());$user=get_user_by('id',$uid);
        if (!$user || !user_can($user,'read')) throw new \DJCatalogSSO\Refused('CMS_ACCOUNT_REFUSED');
        $phase='native_login';
        $logged=djc_wp_native_signon($user);
        if (is_wp_error($logged)) {$nativeCode=$logged->get_error_code();throw new \DJCatalogSSO\Refused('CMS_NATIVE_LOGIN_REFUSED');}
        wp_set_current_user((int)$logged->ID);
        // wp_signon retains normal authenticate/wp_login hooks, including Two-Factor UI.
        $phase='redirect';\DJCatalogSSO\Protocol::headers();wp_safe_redirect($landing,303);exit;
    } catch (\Throwable $failure) { djc_wp_json(djc_wp_failure($failure,$phase,$nativeCode),403); }
},PHP_INT_MAX);
