<?php
\defined('_JEXEC') or die;
use Joomla\CMS\Factory;
use Joomla\CMS\Uri\Uri;
use Joomla\Database\DatabaseInterface;
use Joomla\Registry\Registry;
class plgSystemDjcatalogssoInstallerScript {
 public function preflight($type,$parent):bool { return version_compare(PHP_VERSION,'8.1.0','>=') && version_compare(JVERSION,'5.0.0','>='); }
 public function postflight($type,$parent):void {
  $db=Factory::getContainer()->get(DatabaseInterface::class);$q=$db->getQuery(true)->select($db->quoteName(['extension_id','params']))->from($db->quoteName('#__extensions'))->where($db->quoteName('type')."='plugin'")->where($db->quoteName('folder')."='system'")->where($db->quoteName('element')."='djcatalogsso'");$row=$db->setQuery($q)->loadObject();if(!$row)return;
  $params=new Registry($row->params);
  if (!$params->get('instance_id'))$params->set('instance_id',bin2hex(random_bytes(16)));
  $root=Uri::root();if (!$params->get('canonical_root') && str_starts_with($root,'https://'))$params->set('canonical_root',$root);
  $q=$db->getQuery(true)->update($db->quoteName('#__extensions'))->set($db->quoteName('params').'='.$db->quote((string)$params))->where($db->quoteName('extension_id').'='.(int)$row->extension_id);$db->setQuery($q)->execute();
 }
}
