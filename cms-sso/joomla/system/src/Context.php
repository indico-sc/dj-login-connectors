<?php
namespace DJ\Plugin\System\Catalogsso;
use DJCatalogSSO\{Protocol,Refused};
use Joomla\CMS\Factory;
use Joomla\CMS\User\UserFactoryInterface;
use Joomla\Registry\Registry;
use Joomla\Database\DatabaseInterface;
final class Context {
    public static function protocol(DatabaseInterface $db,Registry $params):Protocol {
        return new Protocol(new Store($db),rtrim((string)$params->get('canonical_root',''),'/').'/',(string)$params->get('instance_id',''));
    }
    public static function version(int $id):string {
        $user=Factory::getContainer()->get(UserFactoryInterface::class)->loadUserById($id);
        if (!$user->id || $user->block || $user->requireReset || !$user->authorise('core.login.admin')) return '';
        return hash_hmac('sha256',$id.'|'.$user->password,(string)Factory::getApplication()->get('secret'));
    }
}
