<?php
require_once(APPPATH.'controllers/abstract/admin.php');

/**
 * Server side of the TinyMCE "images" plugin, available to logged in admins only.
 * 
 * @package images
 */
class Image_manager extends Admin
{
    /**
     * Refuse everyone but admins. Checked here because inherited public methods
     * are reachable by URL too.
     *
     * @return \Image_manager
     */
	public function __construct()
	{
		parent::__construct();

		if(!$this->_is_logged())
		{
			set_status_header(403);
			exit('Access denied');
		}
	}

    /**
     * Run the plugin's connector script.
     *
     * @return void
     */
	public function index()
	{
		require FCPATH.'js/tiny_mce/plugins/images/connector/php/index.php';
	}
}
