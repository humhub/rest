<?php

/**
 * @link https://www.humhub.org/
 * @copyright Copyright (c) 2023 HumHub GmbH & Co. KG
 * @license https://www.humhub.com/licences
 */

namespace humhub\modules\rest\components\auth;

use Exception;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use humhub\modules\rest\components\BaseController;
use humhub\modules\rest\models\JwtAuthForm;
use humhub\modules\user\models\User;
use Yii;
use yii\filters\auth\HttpBearerAuth;

class JwtAuth extends HttpBearerAuth
{
    /**
     * The token payload is readable by anyone who has the token, so it must not contain the raw auth key.
     */
    public static function hashAuthKey(User $user, string $jwtKey): string
    {
        return hash_hmac('sha256', (string)$user->getAuthKey(), $jwtKey);
    }

    /**
     * Uses the check of the current controller, so its overrides apply to JWT as well.
     */
    protected function isUserEnabled(User $identity): bool
    {
        $controller = Yii::$app->controller;

        return $controller instanceof BaseController
            ? $controller->isUserEnabled($identity)
            : BaseController::isApiUserEnabled($identity);
    }

    public function authenticate($user, $request, $response)
    {
        $authHeader = $request->getHeaders()->get($this->header);

        if ($request->getHeaders()->get($this->header) && $this->pattern !== null && preg_match($this->pattern, (string) $authHeader, $matches)) {
            $token = $matches[1];

            try {
                $jwtKey = JwtAuthForm::getInstance()->jwtKey;
                $validData = JWT::decode($token, new Key($jwtKey, 'HS512'));
                if (
                    !empty($validData->uid)
                    && is_string($validData->auth_key_hash ?? null)
                    && ($identity = User::find()->andWhere(['user.id' => $validData->uid])->active()->one())
                    && hash_equals(self::hashAuthKey($identity, $jwtKey), $validData->auth_key_hash)
                    && $this->isUserEnabled($identity)
                    && $user->login($identity)
                ) {
                    return $identity;
                }
            } catch (Exception) {
                return null;
            }
        }

        return null;
    }
}
