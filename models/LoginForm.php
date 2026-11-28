<?php

namespace app\models;

use Yii;
use yii\base\Model;
use yii\db\Expression;

/**
 * LoginForm is the model behind the login form.
 *
 * @property-read User|null $user This property is read-only.
 *
 */
class LoginForm extends Model
{
    public $email;
    public $password;
    public $rememberMe = true;

    /**
     * @var bool whether the password is right but the address is not confirmed yet, see EmailConfirmation
     */
    public $isUnconfirmed = false;

    private $_user = false;

    public function attributeLabels()
    {
        return [
            'email' => 'Email cím',
            'password' => 'Jelszó',
            'rememberMe' => 'Maradj bejelentkezve',
        ];
    }

    /**
     * @return array the validation rules.
     */
    public function rules()
    {
        return [
            // username and password are both required
            [['email', 'password'], 'required', 'message' => 'A mezőt kötelező kitölteni.'],
            // rememberMe must be a boolean value
            ['rememberMe', 'boolean'],
            // password is validated by validatePassword()
            ['password', 'validatePassword'],
        ];
    }

    /**
     * Validates the password.
     * This method serves as the inline validation for password.
     *
     * @param string $attribute the attribute currently being validated
     * @param array $params the additional name-value pairs given in the rule
     */
    public function validatePassword($attribute, $params)
    {
        if (!$this->hasErrors()) {
            $user = $this->getUser();

            if (!$user || !$user->validatePassword($this->password)) {
                $this->addError($attribute, 'Hibás email cím vagy jelszó.');
            } elseif ($user->isDeactivated()) {
                $this->addError($attribute, User::DEACTIVATED_MESSAGE);
            } elseif (!$user->isEmailConfirmed()) {
                $this->isUnconfirmed = true;
                $this->addError($attribute, 'Még nem erősítetted meg az email címed. Kattints a linkre, amit a regisztráció után küldtünk.');
            }
        }
    }

    /**
     * Logs in a user using the provided username and password.
     * Every attempt is logged if the email address belongs to a user.
     * @return bool whether the user is logged in successfully
     */
    public function login()
    {
        $isSuccessful = false;

        try {
            $isSuccessful = $this->authenticate();
        } finally {
            if (!$this->hasErrors('email') && $this->getUser()) {
                Activity::log(
                    $this->getUser()->id,
                    $isSuccessful ? Activity::TYPE_LOGIN : Activity::TYPE_LOGIN_FAILED
                );
            }
        }

        return $isSuccessful;
    }

    /**
     * @return bool whether the user is logged in successfully
     * @throws \Exception
     */
    private function authenticate()
    {
        if ($this->validate()) {
            $user = $this->getUser();
            $user->last_login = new Expression("NOW()");

            if (!$user->save()) {
                throw new \Exception("Utolsó belépés dátumát nem sikerült menteni.");
            } else {
                return Yii::$app->user->login($user, $this->rememberMe ? 3600*24*30 : 0);
            }
        }
        return false;
    }

    /**
     * Finds user by [[username]]
     *
     * @return User|null
     */
    public function getUser()
    {
        if ($this->_user === false) {
            $this->_user = User::findByEmail($this->email);
        }

        return $this->_user;
    }
}
