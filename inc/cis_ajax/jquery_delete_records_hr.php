<?php
// 2026-12-25 delete links of the HR screens: same checks as every other delete. It took table, column and value from the page as they
// came, so any logged in user could change any row of any table (make itself admin, for example)
define('BIE_HR_DELETE', 1);
require 'jquery_delete_records.php';
