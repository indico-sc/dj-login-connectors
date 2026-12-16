<?php
namespace DJ\Plugin\Authentication\Catalogsso;
\defined('_JEXEC') or die;
use Joomla\CMS\Authentication\Authentication;
use Joomla\CMS\Event\User\AuthenticationEvent;
use Joomla\CMS\Factory;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\CMS\User\UserFactoryInterface;
use Joomla\Database\DatabaseAwareTrait;
use Joomla\Event\SubscriberInterface;
use Joomla\Registry\Registry;
final class Extension extends CMSPlugin implements SubscriberInterface {
    use DatabaseAwareTrait;
    public static function getSubscribedEvents():array { return ['onUserAuthenticate'=>'authenticateTicket']; }
    public function authenticateTicket(AuthenticationEvent $event):void {
        $c=$event->getCredentials();if (!isset($c['djc_ticket']) || !is_string($c['djc_ticket'])) return;
        $response=$event->getAuthenticationResponse();$response->status=Authentication::STATUS_FAILURE;
        try {
            if (!$this->getApplication()->isClient('administrator')) return;
            $system=PluginHelper::getPlugin('system','djcatalogsso');if (!$system) return;
            $folder=JPATH_PLUGINS.'/system/djcatalogsso/src/';
            foreach (['Protocol.php','Store.php','Context.php'] as $name) require_once $folder.$name;
            $params=new Registry($system->params);$p=\DJ\Plugin\System\Catalogsso\Context::protocol($this->getDatabase(),$params);
            $uid=$p->redeem($c['djc_ticket'],[\DJ\Plugin\System\Catalogsso\Context::class,'version'],time());
            $user=Factory::getContainer()->get(UserFactoryInterface::class)->loadUserById($uid);
            if (!$user->id || $user->block || $user->requireReset || !$user->authorise('core.login.admin')) return;
            $response->type='DJCatalogSSO';$response->username=$user->username;$response->fullname=$user->name;$response->email=$user->email;$response->language=$user->getParam('admin_language');$response->status=Authentication::STATUS_SUCCESS;
            // Same primary-authentication contract as Joomla's own password plugin.
        } catch (\Throwable) { $response->status=Authentication::STATUS_FAILURE; }
        finally { $event->stopPropagation(); }
    }
}
