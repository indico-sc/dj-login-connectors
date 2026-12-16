<?php
namespace DJ\Plugin\System\Catalogsso;
use DJCatalogSSO\Refused;
use Joomla\Database\DatabaseInterface;
final class Store implements \DJCatalogSSO\Store {
    public function __construct(private DatabaseInterface $db) {}
    public function fetch(string $id):?array {
        try {
            $q=$this->db->getQuery(true)->select($this->db->quoteName(['expires','body']))->from($this->db->quoteName('#__dj_catalog_sso'))->where($this->db->quoteName('id').'='.$this->db->quote($id));
            $r=$this->db->setQuery($q)->loadAssoc();return $r?['expires'=>(int)$r['expires'],'body'=>$r['body']]:null;
        } catch (\Throwable) { throw new Refused('CMS_STORE_UNAVAILABLE'); }
    }
    public function add(string $id,int $expires,string $body):bool {
        try {
            $q=$this->db->getQuery(true)->insert($this->db->quoteName('#__dj_catalog_sso'))->columns($this->db->quoteName(['id','expires','body']))->values($this->db->quote($id).','.$expires.','.$this->db->quote($body));$this->db->setQuery($q)->execute();return true;
        } catch (\Throwable) {
            if ($this->fetch($id)!==null) return false;
            throw new Refused('CMS_STORE_UNAVAILABLE');
        }
    }
    public function replace(string $id,string $expected,int $expires,string $body):bool {
        $q=$this->db->getQuery(true)->update($this->db->quoteName('#__dj_catalog_sso'))->set($this->db->quoteName('expires').'='.$expires)->set($this->db->quoteName('body').'='.$this->db->quote($body))->where($this->db->quoteName('id').'='.$this->db->quote($id))->where($this->db->quoteName('body').'='.$this->db->quote($expected));
        $this->db->setQuery($q)->execute();return (int)$this->db->getAffectedRows()===1;
    }
    public function remove(string $id,string $expected):bool {
        $q=$this->db->getQuery(true)->delete($this->db->quoteName('#__dj_catalog_sso'))->where($this->db->quoteName('id').'='.$this->db->quote($id))->where($this->db->quoteName('body').'='.$this->db->quote($expected));$this->db->setQuery($q)->execute();return (int)$this->db->getAffectedRows()===1;
    }
    public function purge(int $before):void { $q=$this->db->getQuery(true)->delete($this->db->quoteName('#__dj_catalog_sso'))->where($this->db->quoteName('expires').'<'.$before);$this->db->setQuery($q)->execute(); }
}
