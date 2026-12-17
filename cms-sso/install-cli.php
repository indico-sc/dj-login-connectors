<?php
/** Native CMS installation from an owner-controlled private stage. No web endpoint. */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
ini_set('display_errors','0');
$phase='arguments';$result=['state'=>'CMS_CONNECTOR_INSTALL_STOP','catalog_credentials_read'=>false,'secret_values_returned'=>false,'user_or_role_changes'=>0];
ob_start();
function stopInstall(string $code): never { throw new RuntimeException($code); }
function packageChecked(string $file,string $pin): ZipArchive {
 if (!preg_match('/^[a-f0-9]{64}$/D',$pin) || is_link($file) || !is_file($file) || !hash_equals($pin,hash_file('sha256',$file))) stopInstall('PACKAGE_PIN_REFUSED');
 $zip=new ZipArchive();if($zip->open($file)!==true)stopInstall('PACKAGE_UNAVAILABLE');
 for($i=0;$i<$zip->numFiles;$i++) { $name=$zip->getNameIndex($i);if(!$name || str_starts_with($name,'/') || str_contains($name,'\\') || in_array('..',explode('/',$name),true))stopInstall('PACKAGE_PATH_REFUSED'); }
 return $zip;
}
function installedPackageMatches(string $cms,string $root,string $file,string $pin): void {
 $z=packageChecked($file,$pin);
 if($cms==='wordpress'){
  $expected=[];for($i=0;$i<$z->numFiles;$i++){$n=$z->getNameIndex($i);$expected[]=$root.'/wp-content/plugins/'.$n;$f=$root.'/wp-content/plugins/'.$n;if(!is_file($f)||is_link($f)||!hash_equals(hash('sha256',$z->getFromIndex($i)),hash_file('sha256',$f)))stopInstall('PREVIOUS_CODE_MISMATCH');}
  foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/wp-content/plugins/dj-catalogue-sso',FilesystemIterator::SKIP_DOTS)) as $f){if($f->isLink()||!in_array($f->getPathname(),$expected,true))stopInstall('PREVIOUS_FOREIGN_FILE');}
 }else{
  foreach(['system','authentication'] as $g){$bytes=$z->getFromName('plg_'.$g.'_djcatalogsso.zip');if(!is_string($bytes))stopInstall('PREVIOUS_PACKAGE_REFUSED');$tmp=__DIR__.'/previous-'.$g.'.zip';if(is_link($tmp)||(is_file($tmp)&&!hash_equals(hash('sha256',$bytes),hash_file('sha256',$tmp))))stopInstall('PREVIOUS_PACKAGE_CONFLICT');file_put_contents($tmp,$bytes);chmod($tmp,0600);$nested=packageChecked($tmp,hash('sha256',$bytes));for($i=0;$i<$nested->numFiles;$i++){$n=$nested->getNameIndex($i);$f=$root.'/plugins/'.$g.'/djcatalogsso/'.$n;if(!is_file($f)||is_link($f)||!hash_equals(hash('sha256',$nested->getFromIndex($i)),hash_file('sha256',$f)))stopInstall('PREVIOUS_CODE_MISMATCH');}$nested->close();}
 }$z->close();
}
try {
 $o=getopt('',['cms:','root:','url:','check-only','previous-package:']);
 $cms=$o['cms']??'';$given=$o['root']??'';$root=realpath($given);$base=$o['url']??'';$url=parse_url($base);
 if(!in_array($cms,['wordpress','joomla'],true) || !$root || $root!==rtrim($given,'/') || is_link($given) || PHP_VERSION_ID<80100 || !$url || ($url['scheme']??'')!=='https' || empty($url['host']) || isset($url['user']) || isset($url['pass']) || isset($url['query']) || isset($url['fragment']) || !str_ends_with($base,'/') || preg_match('/[\x00-\x20\x7f]/',$base))stopInstall('INSTALLATION_ARGUMENTS_REFUSED');
 $stage=realpath(__DIR__);if(!$stage || str_starts_with($stage,$root.'/'))stopInstall('PRIVATE_STAGE_REQUIRED');
 if(!is_file($root.($cms==='wordpress'?'/wp-load.php':'/cli/joomla.php')))stopInstall('CMS_MARKER_MISSING');
 $manifest=json_decode(file_get_contents($stage.'/BUILD.json'),true,32,JSON_THROW_ON_ERROR);
 if(($manifest['format']??'')!=='dj-cms-sso-artifacts/1' || ($manifest['candidate_worktree_dirty']??true)!==false || !preg_match('/^[a-f0-9]{40}$/D',$manifest['source_revision']??''))stopInstall('SOURCE_PIN_UNCONFIRMED');
 $name=$cms==='wordpress'?'dj-catalogue-sso-wordpress.zip':'pkg_djcatalogsso-joomla.zip';$package=$stage.'/'.$name;$zip=packageChecked($package,$manifest['files'][$name]??'');$zip->close();
 $result['source_revision']=$manifest['source_revision'];$result['cms']=$cms;
 $upgrade=isset($o['previous-package']);
 if($upgrade){$oldPins=['wordpress'=>'ddeda2b4299c56d7fb1057b0e40724e823609c10d27f6ce4e37faceb547af13c','joomla'=>'cdbb20733cc769bfe22f68ed703f0a579119bc48998c128a799f2003da7e7389'];$additional=['wordpress'=>'cef4b7bb8354a716788ebc02ba5e66e2f83180f2b2684469192f6540c15b15c8','joomla'=>'c5a56a0720024b59be9f9a6c89239051f8d756eccd895b70572dd362ee3c0936'];$actual=is_file($o['previous-package'])?hash_file('sha256',$o['previous-package']):'';if(!in_array($actual,[$oldPins[$cms],$additional[$cms],$cms==='wordpress'?'784d05ab723a0228b8a8259fea142a6fe0ffc9674b76461dda2a43329b95c9e1':'30441d5e7fdd158f762a87cff54dd5baa4ebd314b6bd3eae57a292feace96b4f',$cms==='wordpress'?'dfc3769b78c05ce3602282ed56261a0028b106249c1506b34d14a322af97e008','5735fef87e95c86b5bcd9aad3735e7adcbe8123bb0cd107d8c1204add1910cf0','1bf65151a224e3d5f694e72566024b7cf829d11764f0dfb3adb46851fca2b3d1','23be85f9dbdbfd7496d3f6f5649480ae057bd921b237ae251b1fe3c1b02b7654','34d0d140d42797341b343023098423010bf5a50071c6f85680e56b20dc8cd03f':'da5381906ba630698d5444e385dbdb89b4b8083bf12abe2acd526b113e8207f3','2d78c998107d813afd98531cafa307e7c422a9b094a9a438bf171c311f5b5b85','c4077a351678753956e8c71cc3ebb1173b026eeb00ba0902ac1b44a2ea128731','97a0aea83c69b8c726c85567423c54042df49004ff40ecffb21c736dca44c17a','93b509420bb99d3895f3e928912b7b3cc458475f4449b6b0611a972467e831b6'],true))stopInstall('PREVIOUS_PACKAGE_REFUSED');installedPackageMatches($cms,$root,$o['previous-package'],$actual);$result['previous_code_verified']=true;}
 if(isset($o['check-only']))$result['state']='CMS_CONNECTOR_INSTALL_TARGET_CHECKED';
 else {
  $phase='native_bootstrap';$_SERVER['HTTPS']='on';$_SERVER['HTTP_HOST']=$url['host'].(isset($url['port'])?':'.$url['port']:'');$_SERVER['SERVER_PORT']=(string)($url['port']??443);$_SERVER['REQUEST_METHOD']='GET';$_SERVER['SCRIPT_NAME']=rtrim($url['path']??'','/').($cms==='wordpress'?'/wp-admin/index.php':'/administrator/index.php');$_SERVER['PHP_SELF']=$_SERVER['SCRIPT_NAME'];$_SERVER['REQUEST_URI']=$_SERVER['SCRIPT_NAME'];
  if($cms==='wordpress') {
   require $root.'/wp-load.php';require_once ABSPATH.'wp-admin/includes/plugin.php';require_once ABSPATH.'wp-admin/includes/file.php';
   if(is_multisite() || rtrim(site_url('/'),'/').'/'!==$base)stopInstall('CMS_INSTALLATION_MISMATCH');
   $plugin='dj-catalogue-sso/dj-catalogue-sso.php';$folder=WP_PLUGIN_DIR.'/dj-catalogue-sso';$phase='native_install';
   if(!is_dir($folder) || $upgrade) {
    require_once ABSPATH.'wp-admin/includes/class-wp-upgrader.php';
    $upgrader=new Plugin_Upgrader(new Automatic_Upgrader_Skin());$ok=$upgrader->install($package,['overwrite_package'=>$upgrade]);
    if($ok!==true)stopInstall('NATIVE_INSTALL_UNCONFIRMED');
   }
   $zip=packageChecked($package,$manifest['files'][$name]);
   for($i=0;$i<$zip->numFiles;$i++) { $n=$zip->getNameIndex($i);$f=WP_PLUGIN_DIR.'/'.$n;if(!is_file($f) || is_link($f) || !hash_equals(hash('sha256',$zip->getFromIndex($i)),hash_file('sha256',$f)))stopInstall('INSTALLED_CODE_MISMATCH'); }$zip->close();
   $phase='native_activation';$active=is_plugin_active($plugin);if(!$active){$ok=activate_plugin($plugin);if(is_wp_error($ok))stopInstall('NATIVE_ACTIVATION_UNCONFIRMED');}
   if(!is_plugin_active($plugin) || !preg_match('/^[a-f0-9]{32}$/D',(string)get_option('dj_catalog_sso_instance','')))stopInstall('ACTIVATION_READBACK_UNCONFIRMED');
   $result['already_active']=$active;
  } else {
   define('_JEXEC',1);define('JPATH_BASE',$root);require $root.'/includes/defines.php';require $root.'/includes/framework.php';
   if(version_compare(JVERSION,'5.0.0','<'))stopInstall('CMS_VERSION_UNSUPPORTED');
   $c=Joomla\CMS\Factory::getContainer();$c->alias('session','session.cli')->alias(Joomla\CMS\Session\Session::class,'session.cli')->alias(Joomla\Session\Session::class,'session.cli')->alias(Joomla\Session\SessionInterface::class,'session.cli');$app=$c->get(Joomla\Console\Application::class);Joomla\CMS\Factory::$application=$app;$app->createExtensionNamespaceMap();
   $db=$c->get(Joomla\Database\DatabaseInterface::class);$phase='native_install';
   $query="SELECT extension_id FROM #__extensions WHERE type='package' AND element='pkg_djcatalogsso'";$existing=(int)$db->setQuery($query)->loadResult();
   if(!$existing || $upgrade){$unpacked=Joomla\CMS\Installer\InstallerHelper::unpack($package,true);if(!$unpacked || !is_dir($unpacked['extractdir']??''))stopInstall('PACKAGE_UNPACK_UNCONFIRMED');$installer=new Joomla\CMS\Installer\Installer();$installer->setDatabase($db);if($installer->install($unpacked['extractdir'])!==true)stopInstall('NATIVE_INSTALL_UNCONFIRMED');}
   $phase='installed_code_readback';$outer=packageChecked($package,$manifest['files'][$name]);
   foreach(['system','authentication'] as $group){$nested=$stage.'/verify-'.$group.'.zip';$bytes=$outer->getFromName('plg_'.$group.'_djcatalogsso.zip');if(!is_string($bytes) || is_link($nested))stopInstall('NESTED_PACKAGE_REFUSED');if(is_file($nested) && !hash_equals(hash('sha256',$bytes),hash_file('sha256',$nested)))stopInstall('NESTED_PACKAGE_CONFLICT');file_put_contents($nested,$bytes);chmod($nested,0600);$part=packageChecked($nested,hash('sha256',$bytes));for($n=0;$n<$part->numFiles;$n++){$entry=$part->getNameIndex($n);$file=$root.'/plugins/'.$group.'/djcatalogsso/'.$entry;if(!is_file($file) || is_link($file) || !hash_equals(hash('sha256',$part->getFromIndex($n)),hash_file('sha256',$file)))stopInstall('INSTALLED_CODE_MISMATCH');}$part->close();}$outer->close();
   $phase='configuration_readback';$rows=$db->setQuery("SELECT extension_id,folder,enabled,params FROM #__extensions WHERE type='plugin' AND element='djcatalogsso' AND folder IN ('system','authentication')")->loadObjectList();if(count($rows)!==2)stopInstall('PLUGIN_READBACK_UNCONFIRMED');
   foreach($rows as $row){if((int)$row->enabled!==1)stopInstall('PLUGIN_NOT_ENABLED');if($row->folder==='system'){$params=new Joomla\Registry\Registry($row->params);if(!preg_match('/^[a-f0-9]{32}$/D',(string)$params->get('instance_id','')))stopInstall('INSTANCE_READBACK_UNCONFIRMED');$old=(string)$params->get('canonical_root','');if($existing && $old!==$base)stopInstall('EXISTING_INSTALLATION_CONFLICT');$params->set('canonical_root',$base);$db->setQuery("UPDATE #__extensions SET params=".$db->quote((string)$params).' WHERE extension_id='.(int)$row->extension_id)->execute();}}
   $db->setQuery('SELECT COUNT(*) FROM #__dj_catalog_sso')->loadResult();$result['already_active']=$existing>0;
  }
  $result['state']='CMS_CONNECTOR_INSTALLED';
 }
} catch(Throwable $e) { $code=$e->getMessage();$result['reason']=preg_match('/^[A-Z_]{1,80}$/D',$code)?$code:'NATIVE_INSTALL_UNCONFIRMED';$result['phase']=$phase; }
ob_end_clean();
$receipt=__DIR__.'/INSTALL-'.($result['cms']??'unknown').'.json';$text=json_encode($result,JSON_THROW_ON_ERROR)."\n";if(!is_link($receipt)){file_put_contents($receipt,$text);chmod($receipt,0600);}echo $text;
exit(in_array($result['state'],['CMS_CONNECTOR_INSTALLED','CMS_CONNECTOR_INSTALL_TARGET_CHECKED'],true)?0:2);
