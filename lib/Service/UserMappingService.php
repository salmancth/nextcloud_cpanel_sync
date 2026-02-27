<?php

declare(strict_types=1);

namespace OCA\CpanelMail\Service;

use OCP\IDBConnection;

class UserMappingService {

    private IDBConnection $db;

    public function __construct(IDBConnection $db) {
        $this->db = $db;
    }

    public function addMapping(string $ncUserId, string $emailAddress): void {
        // Upsert: update if exists, insert if not
        $existing = $this->getMapping($ncUserId);
        if ($existing) {
            $qb = $this->db->getQueryBuilder();
            $qb->update('cpanelmail_mappings')
               ->set('email', $qb->createNamedParameter($emailAddress))
               ->set('updated_at', $qb->createNamedParameter(time()))
               ->where($qb->expr()->eq('nc_user_id', $qb->createNamedParameter($ncUserId)))
               ->execute();
        } else {
            $qb = $this->db->getQueryBuilder();
            $qb->insert('cpanelmail_mappings')
               ->values([
                   'nc_user_id'  => $qb->createNamedParameter($ncUserId),
                   'email'       => $qb->createNamedParameter($emailAddress),
                   'created_at'  => $qb->createNamedParameter(time()),
                   'updated_at'  => $qb->createNamedParameter(time()),
               ])
               ->execute();
        }
    }

    public function getMapping(string $ncUserId): ?array {
        $qb = $this->db->getQueryBuilder();
        $result = $qb->select('*')
                     ->from('cpanelmail_mappings')
                     ->where($qb->expr()->eq('nc_user_id', $qb->createNamedParameter($ncUserId)))
                     ->execute()
                     ->fetch();
        return $result ?: null;
    }

    public function removeMapping(string $ncUserId): void {
        $qb = $this->db->getQueryBuilder();
        $qb->delete('cpanelmail_mappings')
           ->where($qb->expr()->eq('nc_user_id', $qb->createNamedParameter($ncUserId)))
           ->execute();
    }

    public function getAllMappings(): array {
        $qb = $this->db->getQueryBuilder();
        return $qb->select('*')
                  ->from('cpanelmail_mappings')
                  ->orderBy('created_at', 'DESC')
                  ->execute()
                  ->fetchAll();
    }

    public function getMappingByEmail(string $email): ?array {
        $qb = $this->db->getQueryBuilder();
        $result = $qb->select('*')
                     ->from('cpanelmail_mappings')
                     ->where($qb->expr()->eq('email', $qb->createNamedParameter($email)))
                     ->execute()
                     ->fetch();
        return $result ?: null;
    }
}
