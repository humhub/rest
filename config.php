<?php

/**
 * @link https://www.humhub.org/
 * @copyright Copyright (c) 2018 HumHub GmbH & Co. KG
 * @license https://www.humhub.com/licences
 */

use humhub\components\Application;
use humhub\modules\user\models\Password;
use humhub\modules\user\models\User;

return [
    'id' => 'rest',
    'class' => 'humhub\modules\rest\Module',
    'namespace' => 'humhub\modules\rest',
    'events' => [
        [Application::class, Application::EVENT_BEFORE_REQUEST, ['\humhub\modules\rest\Events', 'onBeforeRequest']],
        [User::class, User::EVENT_AFTER_UPDATE, ['\humhub\modules\rest\Events', 'onUserAfterUpdate']],
        [User::class, User::EVENT_BEFORE_SOFT_DELETE, ['\humhub\modules\rest\Events', 'onUserBeforeSoftDelete']],
        [Password::class, Password::EVENT_AFTER_INSERT, ['\humhub\modules\rest\Events', 'onPasswordAfterInsert']],
        ['humhub\modules\legal\services\ExportService', 'collectUserData', ['humhub\modules\rest\Events', 'onLegalModuleUserDataExport']],
    ],
];
