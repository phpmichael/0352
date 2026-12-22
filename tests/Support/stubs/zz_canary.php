<?php if ( ! defined('BASEPATH')) exit('No direct script access allowed');

// Exists in the test site only: raises a warning on purpose, so that HarnessTest
// can check that warnings are really being caught.
class Zz_canary extends CI_Controller
{
    public function index()
    {
        // Not an undefined variable: PHP 7 calls that a notice, which the site hides.
        trigger_error('raised_on_purpose', E_USER_WARNING);
        echo 'canary';
    }
}
