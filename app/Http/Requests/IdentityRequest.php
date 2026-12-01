<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class IdentityRequest extends FormRequest
{
    public function authorize(): bool { return true; }
    public function rules(): array
    {
        $password=\App\Security\AccountPasswordRules::rules();
        $own=['current_password'=>['required','string','max:1000']];
        $manager=['organization_id'=>['required','integer','min:1'],'confirm'=>['accepted']];
        return match ($this->route()->getName()) {
            'admin.employee-access.company'=> $manager+['company_code'=>['required','string','max:12']],
            'admin.employee-access.invite'=> $manager+['identifier_id'=>['nullable','integer','min:1'],'employee_number'=>['nullable','string','max:32'],'channel'=>['required','in:email,qr'],'recipient'=>['required_if:channel,email','nullable','email','max:255']],
            'admin.employee-access.invitation-revoke'=> $manager+['revision'=>['required','integer','min:1']],
            'admin.employee-access.recovery'=> $manager+['identifier_id'=>['required','integer','min:1']],
            'admin.employee-access.recovery-revoke'=> $manager+['revision'=>['required','integer','min:1']],
            'identity.invitation.accept'=>['mode'=>['required','in:new,existing'],'confirm'=>['accepted']]+($this->input('mode')==='existing' ? $own : ['name'=>['required','string','max:255'],'username'=>['required','string','max:32'],'password'=>$password,'personal_email'=>['sometimes','accepted']]),
            'identity.invitation.login'=>[],
            'identity.contact.update'=> $own+['role_email'=>['nullable','email','max:255'],'phone'=>['nullable','string','max:40']],
            'identity.username'=> $own+['username'=>['required','string','max:32']],
            'identity.email.request'=> $own+['email'=>['required','email','max:255'],'personal'=>['accepted']],
            'identity.codes'=> $own,
            'identity.password'=> $own+['password'=>$password],
            'identity.recover.email'=>['email'=>['required','email','max:255']],
            'identity.recover.code'=>['username'=>['required','string','max:32'],'recovery_code'=>['required','string','max:100'],'password'=>$password],
            'identity.challenge.consume'=>['confirm'=>['accepted']]+($this->input('purpose')==='verify_email' ? ['purpose'=>['required','in:verify_email']] : ['purpose'=>['required','in:recovery'],'password'=>$password]),
            'identity.case.prove'=>['recovery_code'=>['required','string','max:100']],
            'identity.review','identity.review-revoke'=> $own+['revision'=>['required','integer','min:1'],'confirm'=>['accepted']],
            default=>[],
        };
    }
    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            $allowed=array_merge(array_keys($this->rules()),['_token','_method']);
            if (array_key_exists('password',$this->rules())) $allowed[]='password_confirmation';
            foreach (array_keys($this->all()) as $key) if (! in_array($key,$allowed,true)) $validator->errors()->add($key,'Campo no permitido.');
        });
    }
}
