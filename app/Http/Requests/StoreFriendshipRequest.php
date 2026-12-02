<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreFriendshipRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'email' => [
                'required',
                'email',
                // "someone other than me" is checked by id, not by text: the email column ignores
                // letter case, so "Me@Mail.com" slipped past notIn([$myEmail]) and befriended myself
                Rule::exists('users', 'email')->whereNot('id', $this->user()->id),
            ],
        ];
    }
}
