<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Laravel\Socialite\Facades\Socialite;
use App\Models\User;
use Illuminate\Support\Facades\Auth;

class GoogleController extends Controller
{
    public function redirectToGoogle()
    {
        return Socialite::driver('google')->redirect();
    }


    public function handleGoogleCallback()
    {
        try {

            $googleUser = Socialite::driver('google')->user();


            $user = User::updateOrCreate(

                [
                    'email' => $googleUser->getEmail()
                ],

                [
                    'name' => $googleUser->getName(),
                    'google_id' => $googleUser->getId(),
                    'avatar' => $googleUser->getAvatar(),
                    'password' => bcrypt('google-password')
                ]

            );


            Auth::login($user);


            return redirect('http://localhost:5173/dashboard');


        } catch (\Exception $e) {

            return response()->json([
                'error' => $e->getMessage()
            ],500);

        }
    }
}