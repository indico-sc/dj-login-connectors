<?php
\defined('_JEXEC') or die;
use Joomla\CMS\Factory;
use Joomla\Database\DatabaseInterface;
class pkg_djcatalogssoInstallerScript {
 public function preflight($type,$parent):bool { return version_compare(PHP_VERSION,'8.1.0','>=') && version_compare(JVERSION,'5.0.0','>='); }
 public function postflight($type,$parent):void {
  $db=Factory::getContainer()->get(DatabaseInterface::class);
  foreach(['system','authentication'] as $group){$q=$db->getQuery(true)->update($db->quoteName('#__extensions'))->set($db->quoteName('enabled').'=1')->where($db->quoteName('type')."='plugin'")->where($db->quoteName('folder').'='.$db->quote($group))->where($db->quoteName('element')."='djcatalogsso'");if($group==='authentication')$q->set($db->quoteName('ordering').'=-1000');$db->setQuery($q)->execute();}
 }
}
