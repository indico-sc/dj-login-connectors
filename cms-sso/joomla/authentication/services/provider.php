<?php
\defined('_JEXEC') or die;
use Joomla\CMS\Extension\PluginInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\Database\DatabaseInterface;
use Joomla\DI\Container;
use Joomla\DI\ServiceProviderInterface;
use Joomla\Event\DispatcherInterface;
use DJ\Plugin\Authentication\Catalogsso\Extension;
return new class implements ServiceProviderInterface {
 public function register(Container $container):void {
  $container->set(PluginInterface::class,function(Container $c){
   $plugin=new Extension($c->get(DispatcherInterface::class),(array)PluginHelper::getPlugin('authentication','djcatalogsso'));
   $plugin->setApplication(Factory::getApplication());$plugin->setDatabase($c->get(DatabaseInterface::class));return $plugin;
  });
 }
};
