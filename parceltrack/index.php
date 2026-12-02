<?php
// Convenience only. Prefer configuring the web server document root as public/.
header('Location: public/', true, 302);
exit;
