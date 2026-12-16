<?php
namespace DJ\Plugin\System\Catalogsso;
\defined('_JEXEC') or die;
require_once __DIR__.'/Protocol.php';
require_once __DIR__.'/Store.php';
require_once __DIR__.'/Context.php';
use DJCatalogSSO\{Protocol,Refused};
use Joomla\CMS\Authentication\Authentication;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\CMS\User\UserHelper;
use Joomla\CMS\Uri\Uri;
use Joomla\Database\DatabaseAwareTrait;
use Joomla\Event\SubscriberInterface;
final class Extension extends CMSPlugin implements SubscriberInterface {
    use DatabaseAwareTrait;
    private ?int $responseBuffer=null;
    public static function getSubscribedEvents():array { return ['onAfterInitialise'=>['captureResponse',PHP_INT_MAX],'onBeforeRender'=>'handle']; }
    public function captureResponse():void {
        $app=$this->getApplication();
        if (!$app->isClient('administrator') || !in_array($app->input->getCmd('djc_sso',''),['capabilities','issue','redeem'],true) || headers_sent()) return;
        ob_start(null,32768);$this->responseBuffer=ob_get_level();
    }
    private function responseContextSafe():bool {
        if (http_response_code()>=300) return false;
        foreach ($this->getApplication()->getHeaders() as $header) if (strtolower($header['name'])==='status' && (int)$header['value']>=300) return false;
        if ($this->responseBuffer===null) return true;
        // Never unwind another plugin's buffer or discard a rendered gate/error.
        if (ob_get_level()!==$this->responseBuffer || headers_sent()) return false;
        $body=ob_get_contents();
        return is_string($body) && preg_match('/^(?:[\x09\x0a\x0d\x20]|\xef\xbb\xbf)*$/D',$body)===1;
    }
    private static function canContinue(\Throwable $failure,string $phase,object $identity):bool {
        return $phase==='redirect' && $failure instanceof \TypeError && self::failureDiagnostic($failure)['function']==='Joomla\\Plugin\\System\\Debug\\DataCollector\\QueryCollector::__construct' && (int)($identity->id??0)>0 && !$identity->guest && !$identity->block && !$identity->requireReset && $identity->authorise('core.login.admin');
    }
    private static function continuation(string $entry,string $root):string {
        $u=parse_url($entry);$r=parse_url($root);
        if (Protocol::origin($entry)!==Protocol::origin($root) || ($u['path']??'')!==rtrim($r['path']??'','/').'/administrator/index.php' || isset($u['fragment']) || preg_match('/[\x00-\x20\x7f]/',$entry)) throw new Refused('CMS_CONTINUATION_TARGET_REFUSED');
        $safe=htmlspecialchars($entry,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
        return '<!doctype html><meta charset="utf-8"><meta http-equiv="refresh" content="0;url='.$safe.'"><title>Otwieranie panelu</title><p>Logowanie przyjęte. Otwieranie właściwego panelu…</p><p><a href="'.$safe.'">Kontynuuj do panelu</a></p>';
    }
    private function responseHeaders(string $type,int $status=200,string $nonce=''):void {
        // Keep PHP headers and Joomla's queued response consistent, including
        // hosts which flush the framework queue from an output-buffer callback.
        $app=$this->getApplication();
        if ($this->responseBuffer!==null && $this->responseContextSafe()) ob_clean();
        // Response plugins may derive Content-Type from the native Document.
        $app->mimeType=$type;
        $app->getDocument()->setMimeEncoding($type);
        foreach (Protocol::headerValues($nonce) as $name=>$value) $app->setHeader($name,$value,true);
        $app->setHeader('Content-Type',$type.'; charset=utf-8',true);
        $app->setHeader('Status',(string)$status,true);
        $app->sendHeaders();
        Protocol::headers($nonce);header('Content-Type: '.$type.'; charset=utf-8');http_response_code($status);
    }
    private static function failureDiagnostic(\Throwable $failure):array {
        // Code metadata only: no exception values, arguments, URLs or trace.
        $function='unclassified';
        if (preg_match('/^(?:Too few arguments to function )?([A-Za-z_\\\\][A-Za-z0-9_\\\\]*(?:::[A-Za-z_][A-Za-z0-9_]*)?)\(\)/',$failure->getMessage(),$m)) {
            if (str_starts_with($m[1],'Joomla\\') || str_starts_with($m[1],'DJ\\Plugin\\') || in_array($m[1],['header','setcookie','count','array_merge','htmlspecialchars'],true)) $function=$m[1];
        }
        $file=str_replace('\\','/',$failure->getFile());
        $subsystem=match(true){str_contains($file,'/libraries/vendor/joomla/')=>'framework',str_contains($file,'/libraries/src/')=>'cms_core',str_contains($file,'/plugins/')=>'plugin',str_contains($file,'/templates/')=>'template',str_contains($file,'/administrator/components/')=>'component',default=>'unclassified'};
        return ['function'=>$function,'subsystem'=>$subsystem];
    }
    private function json(array $data,int $status=200):never {
        $this->responseHeaders('application/json',$status);
        if (isset($data['cms']) && $data['cms']==='joomla') {
            $phpJson=false;
            foreach (headers_list() as $header) if (str_starts_with(strtolower($header),'content-type: application/json')) $phpJson=true;
            $data['response_diagnostic']=['implementation'=>'joomla-0.1.6','php_json_header'=>$phpJson,'document_json_mime'=>$this->getApplication()->getDocument()->getMimeEncoding()==='application/json','headers_already_sent'=>headers_sent(),'response_buffer_started'=>$this->responseBuffer!==null];
        }
        echo json_encode($data,JSON_THROW_ON_ERROR);$this->getApplication()->close();
    }
    public function handle():void {
        $app=$this->getApplication();$action=$app->input->getCmd('djc_sso','');
        if (!$app->isClient('administrator') || !in_array($action,['capabilities','issue','redeem'],true)) return;
        if (!$this->responseContextSafe()) return;
        $phase='configuration';
        try {
            if (Uri::getInstance()->getScheme()!=='https') throw new Refused('CMS_TLS_REQUIRED');
            $p=Context::protocol($this->getDatabase(),$this->params);$root=rtrim((string)$this->params->get('canonical_root',''),'/').'/';$entry=$root.'administrator/index.php';
            if (Protocol::origin($root)!==Protocol::origin((string)Uri::getInstance())) throw new Refused('CMS_ORIGIN_REFUSED');
            $method=$_SERVER['REQUEST_METHOD']??'GET';
            if ($action==='capabilities') { if ($method!=='GET') throw new Refused('CMS_REQUEST_REFUSED');$this->json($p->capabilities('joomla',$entry)); }
            if ($action==='issue') {
                if ($method!=='POST' || ($_SERVER['HTTP_X_DJ_CATALOG_SSO']??'')!=='1' || !str_starts_with(strtolower($_SERVER['CONTENT_TYPE']??''),'application/json')) throw new Refused('CMS_REQUEST_REFUSED');
                if (!empty($_SERVER['HTTP_ORIGIN']) && $_SERVER['HTTP_ORIGIN']!==Protocol::origin($root)) throw new Refused('CMS_ORIGIN_REFUSED');
                $data=Protocol::input((string)file_get_contents('php://input',false,null,0,16385));$p->checkIssue($data);
                if (!$p->permitIssue((string)($_SERVER['REMOTE_ADDR']??''),$data['username'],time())) { header('Retry-After: 60');$this->json(['error'=>'CMS_RATE_LIMITED'],429); }
                $phase='primary_authentication';$credentials=['username'=>$data['username'],'password'=>$data['password']];$auth=Authentication::getInstance();
                $response=$auth->authenticate($credentials,['action'=>'core.login.admin','silent'=>false]);$credentials=[];$data['password']='';
                if ($response->status!==Authentication::STATUS_SUCCESS) $this->json(['error'=>'CMS_AUTHENTICATION_REFUSED'],401);
                $uid=(int)UserHelper::getUserId($response->username);$version=Context::version($uid);
                if ($version==='') $this->json(['error'=>'CMS_ACCOUNT_REFUSED'],403);
                foreach ($auth->authorise($response,['action'=>'core.login.admin','silent'=>false]) as $a) {
                    if ((int)$a->status & (Authentication::STATUS_EXPIRED|Authentication::STATUS_DENIED)) $this->json(['error'=>'CMS_ACCOUNT_REFUSED'],403);
                }
                $this->json($p->issue($uid,$version,$data['client_nonce'],$data['username'],time()));
            }
            $base=Protocol::baseEntry($entry,$_SERVER['QUERY_STRING']??'');
            if ($method==='GET') {
                if (str_contains(strtolower($_SERVER['HTTP_SEC_PURPOSE']??$_SERVER['HTTP_PURPOSE']??''),'prefetch')) throw new Refused('CMS_PREFETCH_REFUSED');
                $nonce=Protocol::random();$script=Protocol::random();setcookie($p->cookieName(),$nonce,['expires'=>time()+90,'path'=>'/','secure'=>true,'httponly'=>true,'samesite'=>'Strict']);$this->responseHeaders('text/html',200,$script);echo Protocol::bootstrap(Protocol::withAction($base,'redeem'),$nonce,$script);$app->close();
            }
            if ($method!=='POST') throw new Refused('CMS_BROWSER_POST_REFUSED');
            $p->checkPost((string)($_SERVER['HTTP_ORIGIN']??''),(string)($_COOKIE[$p->cookieName()]??''),(string)($_POST['djc_nonce']??''));
            // Authentication plugin consumes the ticket. Normal user/MFA events remain active.
            $phase='native_login';$ok=$app->login(['username'=>'DJC_ONE_TIME_PRIMARY','password'=>'DJC_ONE_TIME_PRIMARY','djc_ticket'=>(string)($_POST['djc_ticket']??'')],['action'=>'core.login.admin','remember'=>false,'silent'=>false]);
            if ($ok!==true) throw new Refused('CMS_NATIVE_LOGIN_REFUSED');
            $phase='redirect';Protocol::headers();$app->redirect($base,303);$app->close();
        } catch (\Throwable $failure) {
            $diagnostic=self::failureDiagnostic($failure);
            // Recover only navigation after successful native authentication and
            // this observed profiler failure. Do not retry login or any callback.
            // The exact protected GET still enforces the CMS's session and MFA.
            $identity=$app->getIdentity();
            if ($identity && self::canContinue($failure,$phase,$identity)) {
                $html=self::continuation($base,$root);
                if (!headers_sent()) $this->responseHeaders('text/html',200);
                echo $html;$app->close();
            }
            $code=match($phase){'native_login'=>'CMS_NATIVE_LOGIN_UNCONFIRMED','redirect'=>match(true){$failure instanceof \TypeError=>'CMS_REDIRECT_TYPE_UNCONFIRMED',$failure instanceof \InvalidArgumentException=>'CMS_REDIRECT_ARGUMENT_UNCONFIRMED',$failure instanceof \RuntimeException=>'CMS_REDIRECT_RUNTIME_UNCONFIRMED',default=>'CMS_REDIRECT_UNCONFIRMED'},default=>'CMS_SSO_REFUSED'};$this->json(['format'=>Protocol::FORMAT,'error'=>$code,'diagnostic'=>self::failureDiagnostic($failure)],403); }
    }
}
