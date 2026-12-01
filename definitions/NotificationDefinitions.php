<?php

/**
 * @link https://www.humhub.org/
 * @copyright Copyright (c) 2019 HumHub GmbH & Co. KG
 * @license https://www.humhub.com/licences
 */

namespace humhub\modules\rest\definitions;

use humhub\modules\notification\components\BaseNotification;
use humhub\modules\notification\models\Notification;
use humhub\modules\space\models\Space;
use humhub\modules\user\models\User;

class NotificationDefinitions
{
    /**
     * @param Notification[] $notifications
     * @return array definitions of the notifications which are viewable by their recipients
     */
    public static function getNotifications(array $notifications): array
    {
        return array_values(array_filter(array_map(self::getNotification(...), $notifications)));
    }

    /**
     * @return array|null null if the recipient cannot (or can no longer) view the source of the notification
     */
    public static function getNotification(Notification $notification): ?array
    {
        $baseNotification = $notification->getBaseModel();

        if (!self::isSourceViewableBy($baseNotification, $notification->user)) {
            return null;
        }

        return [
            'id' => $notification->id,
            'class' => $baseNotification::class,
            'output' => $baseNotification->html(),
            'originator' => UserDefinitions::getUserShort($baseNotification->originator),
            'source' => $baseNotification->source ? SourceDefinitions::getSource($baseNotification->source) : null,
            'createdAt' => $notification->created_at,
        ];
    }

    /**
     * Checks the current access, since the user may have lost it after the notification was sent.
     *
     * Core 1.19.6 provides `BaseNotification::isSourceViewableBy()`, which can be used
     * instead as soon as this is the minimum required version of this module.
     * `BaseNotification::isBlockedForUser()` is not suitable, as it contains rules for sending.
     */
    private static function isSourceViewableBy(BaseNotification $notification, User $user): bool
    {
        if (!$notification->hasContent()) {
            return true;
        }

        $content = $notification->getContent();
        if ($content === null) {
            return false;
        }

        // Public content is viewable even for non-members, which must not apply to invisible Spaces
        $container = $content->container;
        if ($container instanceof Space
            && $container->visibility === Space::VISIBILITY_NONE
            && !$container->isMember($user)) {
            return false;
        }

        return $content->canView($user);
    }
}
