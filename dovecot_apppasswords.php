<?php
/**
 * Dovecot App Passwords
 *
 * Plugin to manage Dovecot application passwords from Roundcube.
 * Uses SQL database for storage with configurable queries and hash methods.
 *
 * @version 1.0.0
 * @license GPL-3.0-or-later
 * @author Lauris van Rijn
 */
class dovecot_apppasswords extends rcube_plugin
{
    public $task = 'settings';

    private $rcmail;
    private $db;

    function init()
    {
        $this->rcmail = rcmail::get_instance();
        $this->load_config();
        $this->add_texts('localization/');
        $this->include_script('dovecot_apppasswords.js');
        $this->include_stylesheet($this->local_skin_path() . '/styles.css');

        // Add to settings actions (tabs)
        $this->add_hook('settings_actions', array($this, 'settings_actions'));

        // Register handlers
        $this->register_action('plugin.dovecot_apppasswords', array($this, 'action_list'));
        $this->register_action('plugin.dovecot_apppasswords-add', array($this, 'action_add'));
        $this->register_action('plugin.dovecot_apppasswords-save', array($this, 'action_save'));
        $this->register_action('plugin.dovecot_apppasswords-delete', array($this, 'action_delete'));
        $this->register_action('plugin.dovecot_apppasswords-created', array($this, 'action_created'));
    }

    /**
     * Add App Passwords to settings tabs
     */
    function settings_actions($args)
    {
        $args['actions'][] = array(
            'action' => 'plugin.dovecot_apppasswords',
            'class'  => 'apppasswords',
            'label'  => 'apppasswords',
            'domain' => 'dovecot_apppasswords',
            'title'  => 'apppasswords',
        );
        return $args;
    }

    /**
     * Check if custom template exists for current skin
     */
    private function has_custom_template($template)
    {
        $skin = $this->rcmail->config->get('skin', 'elastic');
        $path = $this->home . "/skins/{$skin}/templates/{$template}.html";
        return file_exists($path);
    }

    /**
     * List app passwords
     */
    function action_list()
    {
        $this->rcmail->output->set_pagetitle($this->gettext('apppasswords'));
        $this->rcmail->output->include_script('list.js');
        $this->rcmail->output->add_handler('apppasswordslist', array($this, 'render_passwords_list'));
        $this->rcmail->output->set_env('contentframe', 'apppasswords-frame');

        if ($this->has_custom_template('apppasswords')) {
            $this->rcmail->output->send('dovecot_apppasswords.apppasswords');
        } else {
            $this->register_handler('plugin.body', array($this, 'render_fallback_list'));
            $this->rcmail->output->send('plugin');
        }
    }

    /**
     * Show add form
     */
    function action_add()
    {
        $this->rcmail->output->set_pagetitle($this->gettext('create_password'));
        $this->rcmail->output->add_handler('apppasswordform', array($this, 'render_password_form'));

        if ($this->has_custom_template('apppasswordedit')) {
            $this->rcmail->output->send('dovecot_apppasswords.apppasswordedit');
        } else {
            $this->register_handler('plugin.body', array($this, 'render_fallback_add'));
            $this->rcmail->output->send('plugin');
        }
    }

    /**
     * Save new app password
     */
    function action_save()
    {
        $name = trim(rcube_utils::get_input_value('_name', rcube_utils::INPUT_POST));

        if (empty($name)) {
            $this->rcmail->output->show_message($this->gettext('error_name_required'), 'error');
            $this->action_add();
            return;
        }

        // Sanitize name
        $name = preg_replace('/[^\w\s\-_.@]/', '', $name);
        $name = mb_substr($name, 0, 64);

        // Check for duplicate names
        $existing = $this->db_get_app_passwords();
        foreach ($existing as $pw) {
            if (strcasecmp($pw['name'], $name) === 0) {
                $this->rcmail->output->show_message($this->gettext('error_duplicate_name'), 'error');
                $this->action_add();
                return;
            }
        }

        $password = $this->generate_password();
        $result = $this->db_create_app_password($name, $password);

        if ($result['success']) {
            $_SESSION['dovecot_apppassword'] = $password;
            $_SESSION['dovecot_apppassword_name'] = $name;
            $this->rcmail->output->redirect(array('_action' => 'plugin.dovecot_apppasswords-created'));
        } else {
            $this->rcmail->output->show_message($result['error'] ?? $this->gettext('error_creating'), 'error');
            $this->action_add();
        }
    }

    /**
     * Show created password
     */
    function action_created()
    {
        $this->rcmail->output->set_pagetitle($this->gettext('password_created_title'));
        $this->rcmail->output->add_handler('apppasswordresult', array($this, 'render_password_result'));

        if ($this->has_custom_template('apppasswordcreated')) {
            $this->rcmail->output->send('dovecot_apppasswords.apppasswordcreated');
        } else {
            $this->register_handler('plugin.body', array($this, 'render_fallback_created'));
            $this->rcmail->output->send('plugin');
        }
    }

    /**
     * Delete app password (AJAX)
     */
    function action_delete()
    {
        $idx = intval(rcube_utils::get_input_value('_idx', rcube_utils::INPUT_POST));

        $passwords = $this->db_get_app_passwords();

        if (isset($passwords[$idx])) {
            $result = $this->db_delete_app_password($passwords[$idx]['name']);

            if ($result['success']) {
                $this->rcmail->output->show_message($this->gettext('password_deleted'), 'confirmation');
                $this->rcmail->output->command('plugin.apppassword_deleted', array('idx' => $idx));
            } else {
                $this->rcmail->output->show_message($this->gettext('error_deleting'), 'error');
            }
        } else {
            $this->rcmail->output->show_message($this->gettext('error_deleting'), 'error');
        }

        $this->rcmail->output->send();
    }

    // ==================== RENDERERS (for custom templates) ====================

    /**
     * Render passwords list table (used by custom template)
     */
    function render_passwords_list($attrib)
    {
        $attrib += array('id' => 'apppasswords-table');

        $passwords = $this->db_get_app_passwords();

        $table = new html_table(array(
            'id' => $attrib['id'],
            'class' => 'listing iconized',
            'role' => 'listbox',
        ));

        if (is_array($passwords) && !empty($passwords)) {
            foreach ($passwords as $idx => $pw) {
                $table->add_row(array('id' => 'rcmrow' . $idx));
                $table->add(array('class' => 'name'), rcube::Q($pw['name']));
            }
        }

        $this->rcmail->output->set_env('apppasswords', $passwords ?: array());
        $this->rcmail->output->add_gui_object('apppasswordslist', $attrib['id']);

        return $table->show();
    }

    /**
     * Render password form (used by custom template)
     */
    function render_password_form($attrib)
    {
        $attrib += array('id' => 'apppassword-form');

        $table = new html_table(array('cols' => 2, 'class' => 'propform'));

        $input = new html_inputfield(array(
            'name' => '_name',
            'id' => 'apppassword-name',
            'size' => 40,
            'class' => 'form-control',
            'placeholder' => $this->gettext('name_placeholder'),
        ));

        $table->add('title', html::label('apppassword-name', rcube::Q($this->gettext('name'))));
        $table->add(null, $input->show());

        $out = $this->rcmail->output->form_tag(array(
            'id' => $attrib['id'],
            'method' => 'post',
            'action' => './?_task=settings&_action=plugin.dovecot_apppasswords-save',
        ), $table->show());

        $this->rcmail->output->add_gui_object('editform', $attrib['id']);

        return $out;
    }

    /**
     * Render password result (used by custom template)
     */
    function render_password_result($attrib)
    {
        $password = $_SESSION['dovecot_apppassword'] ?? '';
        $name = $_SESSION['dovecot_apppassword_name'] ?? '';

        unset($_SESSION['dovecot_apppassword'], $_SESSION['dovecot_apppassword_name']);

        $out = html::div('boxwarning', rcube::Q($this->gettext('password_warning')));

        $out .= html::p(null, sprintf(
            rcube::Q($this->gettext('password_created_for')),
            rcube::Q($name)
        ));

        $out .= html::div(array('style' => 'text-align:center;margin:20px 0'),
            html::tag('code', array(
                'id' => 'apppassword-value',
                'style' => 'font-size:1.4em;letter-spacing:2px;padding:15px 20px;background:#f5f5f5;display:inline-block;border-radius:4px;user-select:all;'
            ), $password)
        );

        $out .= html::div(array('style' => 'text-align:center'),
            html::tag('button', array(
                'type' => 'button',
                'class' => 'btn btn-secondary button',
                'onclick' => 'navigator.clipboard.writeText(document.getElementById("apppassword-value").textContent).then(function(){rcmail.display_message("' . rcube::JQ($this->gettext('copied')) . '","confirmation")})'
            ), rcube::Q($this->gettext('copy_password')))
        );

        return $out;
    }

    // ==================== FALLBACK RENDERERS (for plugin.html) ====================

    /**
     * Fallback: render full list page
     */
    function render_fallback_list()
    {
        $out = '';

        // --- SECTION 1: CREATE NEW PASSWORD ---
        $out .= html::tag('h2', 'boxtitle', rcube::Q($this->gettext('new_password_legend')));

        $form_content = html::p('hint', rcube::Q($this->gettext('new_password_description')));

        $table = new html_table(array('cols' => 2, 'class' => 'propform'));

        $input = new html_inputfield(array(
            'name' => '_name',
            'id' => 'apppassword-name-fallback',
            'size' => 40,
            'placeholder' => $this->gettext('name_placeholder'),
        ));

        $table->add('title', html::label('apppassword-name-fallback', rcube::Q($this->gettext('name'))));
        $table->add(null, $input->show());

        // Button row
        $table->add(null, '&nbsp;');
        $table->add(null, html::tag('input', array(
            'type' => 'submit',
            'class' => 'button mainaction',
            'value' => $this->gettext('create_button'),
        )));

        $form_content .= $table->show();

        $out .= $this->rcmail->output->form_tag(array(
            'id' => 'apppassword-create-form',
            'method' => 'post',
            'action' => './?_task=settings&_action=plugin.dovecot_apppasswords-save',
        ),
            html::div('boxcontent', $form_content)
        );

        // --- SECTION 2: EXISTING PASSWORDS ---
        $out .= html::tag('h2', 'boxtitle', rcube::Q($this->gettext('existing_passwords')));

        $passwords = $this->db_get_app_passwords();

        $table = new html_table(array(
            'class' => 'records-table listing',
            'id' => 'apppasswords-table-fallback',
            'cellspacing' => '0',
            'cols' => 3,
        ));

        $table->add_header('name', rcube::Q($this->gettext('col_name')));
        $table->add_header('created', rcube::Q($this->gettext('col_created')));
        $table->add_header('action', '&nbsp;');

        if (empty($passwords)) {
            $table->add(array('colspan' => 3, 'class' => 'hint'), rcube::Q($this->gettext('no_passwords')));
        } else {
            foreach ($passwords as $idx => $pw) {
                $delete_btn = html::tag('input', array(
                    'type' => 'button',
                    'class' => 'button',
                    'onclick' => 'return rcmail.command("plugin.dovecot_apppasswords-delete-fallback", ' . $idx . ', this)',
                    'value' => $this->gettext('delete'),
                    'title' => $this->gettext('delete')
                ));

                $created = '';
                if (!empty($pw['created'])) {
                    try {
                        $date = new DateTime($pw['created']);
                        $created = $date->format('Y-m-d H:i');
                    } catch (Exception $e) {
                        $created = $pw['created'];
                    }
                }

                $table->add('name', rcube::Q($pw['name']));
                $table->add('created', $created);
                $table->add('action', $delete_btn);
            }
        }

        $this->rcmail->output->set_env('apppasswords', $passwords ?: array());

        $out .= html::div('boxcontent', $table->show());

        return $out;
    }

    /**
     * Fallback: render add form page
     */
    function render_fallback_add()
    {
        $out = '';

        $out .= html::tag('h2', 'boxtitle', rcube::Q($this->gettext('create_password')));

        $table = new html_table(array('class' => 'propform', 'cols' => 2));

        $input = new html_inputfield(array(
            'name' => '_name',
            'id' => 'apppassword-name',
            'size' => 40,
            'class' => 'form-control',
            'placeholder' => $this->gettext('name_placeholder'),
        ));

        $table->add('title', html::label('apppassword-name', rcube::Q($this->gettext('name'))));
        $table->add(null, $input->show());

        $form = $this->rcmail->output->form_tag(array(
            'id' => 'apppassword-form',
            'method' => 'post',
            'action' => './?_task=settings&_action=plugin.dovecot_apppasswords-save',
        ), $table->show());

        $this->rcmail->output->add_gui_object('editform', 'apppassword-form');

        $out .= html::tag('fieldset', null,
            html::tag('legend', null, rcube::Q($this->gettext('new_password_legend'))) .
            html::p('hint', rcube::Q($this->gettext('new_password_description'))) .
            $form
        );

        $out .= html::div('formbuttons',
            html::tag('button', array(
                'type' => 'button',
                'class' => 'button btn btn-secondary',
                'onclick' => 'history.back()',
            ), rcube::Q($this->gettext('cancel'))) .
            ' ' .
            html::tag('input', array(
                'type' => 'submit',
                'form' => 'apppassword-form',
                'class' => 'button mainaction btn btn-primary',
                'value' => $this->gettext('save'),
            ))
        );

        return html::div('boxcontent formcontent', $out);
    }

    /**
     * Fallback: render created password page
     */
    function render_fallback_created()
    {
        $password = $_SESSION['dovecot_apppassword'] ?? '';
        $name = $_SESSION['dovecot_apppassword_name'] ?? '';

        unset($_SESSION['dovecot_apppassword'], $_SESSION['dovecot_apppassword_name']);

        $out = '';

        $out .= html::tag('h2', 'boxtitle', rcube::Q($this->gettext('password_created_title')));

        $content = html::div('boxwarning', rcube::Q($this->gettext('password_warning')));

        $content .= html::p(null, sprintf(
            rcube::Q($this->gettext('password_created_for')),
            rcube::Q($name)
        ));

        $content .= html::div(array('style' => 'text-align:center;margin:20px 0'),
            html::tag('code', array(
                'id' => 'apppassword-value',
                'style' => 'font-size:1.4em;letter-spacing:2px;padding:15px 20px;background:#f5f5f5;display:inline-block;border-radius:4px;user-select:all;'
            ), $password)
        );

        $content .= html::div(array('style' => 'text-align:center'),
            html::tag('button', array(
                'type' => 'button',
                'class' => 'btn btn-secondary button',
                'onclick' => 'navigator.clipboard.writeText(document.getElementById("apppassword-value").textContent).then(function(){rcmail.display_message("' . rcube::JQ($this->gettext('copied')) . '","confirmation")})'
            ), rcube::Q($this->gettext('copy_password')))
        );

        $out .= html::tag('fieldset', null,
            html::tag('legend', null, rcube::Q($this->gettext('password_created_title'))) .
            $content
        );

        $out .= html::div('formbuttons',
            html::tag('a', array(
                'href' => './?_task=settings&_action=plugin.dovecot_apppasswords',
                'class' => 'button btn btn-primary',
            ), rcube::Q($this->gettext('done')))
        );

        return html::div('boxcontent formcontent', $out);
    }

    // ==================== DATABASE METHODS ====================

    /**
     * Get database connection
     */
    private function get_db()
    {
        if ($this->db !== null) {
            return $this->db;
        }

        $dsn = $this->rcmail->config->get('dovecot_apppasswords_db_dsn');

        if (!empty($dsn)) {
            $this->db = rcube_db::factory($dsn);
            $this->db->set_debug((bool)$this->rcmail->config->get('sql_debug'));
            $this->db->db_connect('w');
        } else {
            $this->db = $this->rcmail->get_dbh();
        }

        return $this->db;
    }

    /**
     * Get username parts for macro substitution
     */
    private function get_user_parts()
    {
        $username = $this->rcmail->get_user_name();

        if (strpos($username, '@') !== false) {
            list($local, $domain) = explode('@', $username, 2);
        } else {
            $local = $username;
            $domain = '';
        }

        // IDN conversion if enabled
        if ($this->rcmail->config->get('dovecot_apppasswords_idn_ascii', false) && !empty($domain)) {
            $domain = idn_to_ascii($domain, IDNA_DEFAULT, INTL_IDNA_VARIANT_UTS46);
        }

        return array(
            'username' => $username,
            'local' => $local,
            'domain' => $domain,
        );
    }

    /**
     * Substitute macros in SQL query
     *
     * Supported macros:
     *   %u - full username
     *   %l - local part (before @)
     *   %d - domain part (after @)
     *   %a - application name
     *   %p - plain password
     *   %c - crypt() hashed password
     *   %D - dovecot hashed password
     *   %n - hash using configured algorithm
     */
    private function substitute_macros($query, $extras = array())
    {
        $user = $this->get_user_parts();
        $db = $this->get_db();

        $replacements = array(
            '%u' => $db->escape($user['username']),
            '%l' => $db->escape($user['local']),
            '%d' => $db->escape($user['domain']),
        );

        // Add application name if provided
        if (isset($extras['application'])) {
            $replacements['%a'] = $db->escape($extras['application']);
        }

        // Add password macros if provided
        if (isset($extras['password'])) {
            $plain = $extras['password'];
            $replacements['%p'] = $db->escape($plain);
            $replacements['%c'] = $db->escape($this->hash_crypt($plain));
            $replacements['%D'] = $db->escape($this->hash_dovecot($plain));
            $replacements['%n'] = $db->escape($this->hash_configured($plain));
        }

        return strtr($query, $replacements);
    }

    /**
     * Hash password using crypt()
     */
    private function hash_crypt($password)
    {
        // Force Blowfish regardless of config for DB compatibility
        // 10 is the cost parameter (standard default)
        // Generate 22 chars of salt
        $salt = '$2a$10$' . $this->random_salt(22) . '$';
        
        // Return pure hash (no {SCHEME} prefix needed for DB-side verification)
        return crypt($password, $salt);
    }

    /**
     * Hash password using dovecot's doveadm pw
     */
    private function hash_dovecot($password)
    {
        $dovecotpw = $this->rcmail->config->get('dovecot_apppasswords_dovecotpw', '/usr/bin/doveadm pw');
        $method = $this->rcmail->config->get('dovecot_apppasswords_dovecotpw_method', 'SSHA512');
        $with_method = $this->rcmail->config->get('dovecot_apppasswords_dovecotpw_with_method', true);

        // Build command
        $cmd = escapeshellcmd($dovecotpw) . ' -s ' . escapeshellarg($method) . ' -p ' . escapeshellarg($password);

        $hash = trim(shell_exec($cmd . ' 2>/dev/null'));

        if (empty($hash)) {
            // Fallback to PHP-based hashing if doveadm is not available
            rcube::raise_error(array(
                'code' => 500,
                'message' => 'Dovecot App Passwords: doveadm pw failed, falling back to crypt()'
            ), true, false);
            return $this->hash_crypt($password);
        }

        // Strip method prefix if not wanted
        if (!$with_method && preg_match('/^\{[^}]+\}(.+)$/', $hash, $matches)) {
            $hash = $matches[1];
        }

        return $hash;
    }

    /**
     * Hash password using configured algorithm
     */
    private function hash_configured($password)
    {
        $algorithm = $this->rcmail->config->get('dovecot_apppasswords_hash_algorithm', 'sha512');
        $base64 = $this->rcmail->config->get('dovecot_apppasswords_hash_base64', false);

        if (!in_array($algorithm, hash_algos())) {
            $algorithm = 'sha512';
        }

        $hash = hash($algorithm, $password, $base64);

        if ($base64) {
            $hash = base64_encode($hash);
        }

        return $hash;
    }

    /**
     * Generate random salt for crypt()
     */
    private function random_salt($length)
    {
        $chars = './0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz';
        $salt = '';

        for ($i = 0; $i < $length; $i++) {
            $salt .= $chars[random_int(0, 63)];
        }

        return $salt;
    }

    /**
     * Get list of app passwords from database
     */
    private function db_get_app_passwords()
    {
        $query = $this->rcmail->config->get('dovecot_apppasswords_select_query');

        if (empty($query)) {
            rcube::raise_error(array(
                'code' => 500,
                'message' => 'Dovecot App Passwords: No select query configured'
            ), true, false);
            return array();
        }

        $db = $this->get_db();
        $sql = $this->substitute_macros($query);

        $result = $db->query($sql);

        if ($db->is_error($result)) {
            rcube::raise_error(array(
                'code' => 500,
                'message' => 'Dovecot App Passwords: Database error: ' . $db->is_error()
            ), true, false);
            return array();
        }

        $passwords = array();

        while ($row = $db->fetch_assoc($result)) {
            $passwords[] = array(
                'name' => $row['application'] ?? $row['name'] ?? '',
                'created' => $row['created'] ?? null,
            );
        }

        return $passwords;
    }

    /**
     * Create a new app password in database
     */
    private function db_create_app_password($name, $password)
    {
        $query = $this->rcmail->config->get('dovecot_apppasswords_insert_query');

        if (empty($query)) {
            return array('success' => false, 'error' => $this->gettext('error_no_insert_query'));
        }

        $db = $this->get_db();
        $sql = $this->substitute_macros($query, array(
            'password' => $password,
            'application' => $name,
        ));

        $result = $db->query($sql);

        if ($db->is_error($result)) {
            rcube::raise_error(array(
                'code' => 500,
                'message' => 'Dovecot App Passwords: Insert error: ' . $db->is_error()
            ), true, false);
            return array('success' => false, 'error' => $this->gettext('error_creating'));
        }

        if ($db->affected_rows($result)) {
            return array('success' => true);
        }

        return array('success' => false, 'error' => $this->gettext('error_creating'));
    }

    /**
     * Delete an app password from database
     */
    private function db_delete_app_password($name)
    {
        $query = $this->rcmail->config->get('dovecot_apppasswords_delete_query');

        if (empty($query)) {
            return array('success' => false, 'error' => $this->gettext('error_no_delete_query'));
        }

        $db = $this->get_db();
        $sql = $this->substitute_macros($query, array(
            'application' => $name,
        ));

        $result = $db->query($sql);

        if ($db->is_error($result)) {
            rcube::raise_error(array(
                'code' => 500,
                'message' => 'Dovecot App Passwords: Delete error: ' . $db->is_error()
            ), true, false);
            return array('success' => false, 'error' => $this->gettext('error_deleting'));
        }

        if ($db->affected_rows($result)) {
            return array('success' => true);
        }

        return array('success' => false, 'error' => $this->gettext('error_deleting'));
    }

    /**
     * Generate a random password
     */
    private function generate_password()
    {
        $length = $this->rcmail->config->get('dovecot_apppasswords_password_length', 16);

        // Exclude confusing characters (0, O, l, 1, I)
        $chars = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKMNPQRSTUVWXYZ23456789';
        $password = '';

        for ($i = 0; $i < $length; $i++) {
            $password .= $chars[random_int(0, strlen($chars) - 1)];
        }

        return $password;
    }
}
