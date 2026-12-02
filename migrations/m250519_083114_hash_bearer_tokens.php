<?php

use yii\db\Migration;
use yii\db\Query;

class m250519_083114_hash_bearer_tokens extends Migration
{
    public function safeUp()
    {
        $tokens = (new Query())
            ->select(['id', 'token'])
            ->from('rest_user_bearer_tokens')
            ->all($this->db);

        foreach ($tokens as $token) {
            // Already a SHA-256 hash (a token in plain text has 86 characters), e.g. a token created while this
            // migration was still pending
            if (strlen($token['token']) === 64 && ctype_xdigit($token['token'])) {
                continue;
            }

            $this->db->createCommand()
                ->update('rest_user_bearer_tokens', ['token' => hash('sha256', $token['token'])], ['id' => $token['id']])
                ->execute();
        }
    }

    public function safeDown()
    {
        echo "m250519_083114_hash_bearer_tokens cannot be reverted.\n";

        return false;
    }
}
