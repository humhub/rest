<?php

/**
 * @link https://www.humhub.org/
 * @copyright Copyright (c) 2019 HumHub GmbH & Co. KG
 * @license https://www.humhub.com/licences
 */

namespace humhub\modules\rest\controllers\activity;

use humhub\modules\activity\components\ActiveQueryActivity;
use humhub\modules\activity\models\Activity;
use humhub\modules\content\models\ContentContainer;
use humhub\modules\rest\components\BaseController;
use humhub\modules\rest\definitions\ActivityDefinitions;
use humhub\modules\user\models\User;
use Yii;

class ActivityController extends BaseController
{
    public function actionIndex()
    {
        $results = [];

        $query = Activity::find()
            ->where(['!=', Activity::tableName() . '.created_by', Yii::$app->user->id])
            ->orderBy([Activity::tableName() . '.created_at' => SORT_DESC])
            ->visible()
            ->subscribedContentContainers(Yii::$app->user->identity);
        $this->excludeBlockedUsers($query);

        $pagination = $this->handlePagination($query, 10);
        foreach ($query->all() as $activity) {
            $results[] = ActivityDefinitions::getActivity($activity);
        }
        return $this->returnPagination($query, $pagination, $results);
    }

    public function actionView($id)
    {
        $query = Activity::find()
            ->where([Activity::tableName() . '.id' => $id])
            ->visible()
            ->subscribedContentContainers(Yii::$app->user->identity);
        $activity = $this->excludeBlockedUsers($query)->one();

        if (!$activity instanceof Activity) {
            return $this->returnError(404, 'Activity not found');
        }

        return ActivityDefinitions::getActivity($activity);
    }

    public function actionFindByContainer($containerId)
    {
        $results = [];

        $contentContainer = ContentContainer::findOne(['id' => $containerId]);
        if ($contentContainer === null) {
            return $this->returnError(404, 'Content container not found!');
        }

        $query = Activity::find()
            ->andWhere(['!=', Activity::tableName() . '.created_by', Yii::$app->user->id])
            ->orderBy([Activity::tableName() . '.created_at' => SORT_DESC])
            ->visible()
            ->contentContainer($contentContainer, Yii::$app->user->identity);
        $this->excludeBlockedUsers($query);

        $pagination = $this->handlePagination($query, 10);
        foreach ($query->all() as $activity) {
            $results[] = ActivityDefinitions::getActivity($activity);
        }
        return $this->returnPagination($query, $pagination, $results);
    }

    /**
     * Leaves out the activities of the users the current user has blocked, as the activity box does
     */
    private function excludeBlockedUsers(ActiveQueryActivity $query): ActiveQueryActivity
    {
        $user = Yii::$app->user->getIdentity();

        return $user instanceof User ? $query->excludeBlockedUsers($user) : $query;
    }
}
