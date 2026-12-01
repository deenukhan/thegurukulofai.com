<?php
/**
 * TEMPORARY colour switcher, while Deenu picks one of the three colour sets.
 *
 * The sets themselves are token blocks in admin.css ([data-theme="forest|teal|lime"]).
 * ?theme=x stores the choice in this browser's session and goes back to the page; the
 * sidebar shows three swatches under "Colours". No JavaScript.
 *
 * To remove it once a set is chosen: set ADMIN_THEME_DEFAULT below to the choice (or
 * make that set the :root block in admin.css), delete admin_theme_switch() and
 * admin_theme_picker() and their two calls in index.php, and the .swatches rules in
 * admin.css. admin_theme() can then simply return the chosen name.
 */

const ADMIN_THEMES = ['forest' => 'Forest', 'teal' => 'Teal', 'lime' => 'Lime'];
const ADMIN_THEME_DEFAULT = 'forest';

/** The colour set for this page: the session's pick, or the default. */
function admin_theme(): string
{
    $pick = is_string($_SESSION['theme'] ?? null) ? $_SESSION['theme'] : '';
    return isset(ADMIN_THEMES[$pick]) ? $pick : ADMIN_THEME_DEFAULT;
}

/** ?theme=x: remember it in the session, then go back to the same page without it. */
function admin_theme_switch(): void
{
    $pick = $_GET['theme'] ?? null;
    if (!is_string($pick) || ($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
        return;
    }
    if (isset(ADMIN_THEMES[$pick])) {
        $_SESSION['theme'] = $pick;
    }
    $rest = array_filter(array_diff_key($_GET, ['theme' => 1, 'auto' => 1]), 'is_string');
    header('Location: ' . admin_url($rest), true, 303);
    exit;
}

/** The three swatches for the sidebar. */
function admin_theme_picker(): string
{
    $here = array_filter(array_diff_key($_GET, ['theme' => 1, 'auto' => 1, 'export' => 1]), 'is_string');
    $html = '<nav class="swatches" aria-label="Colours"><span>Colours</span>';
    foreach (ADMIN_THEMES as $key => $label) {
        $on = $key === admin_theme();
        $html .= '<a class="swatch swatch-' . $key . ($on ? ' on' : '') . '" href="' . h(admin_url($here + ['theme' => $key])) . '"'
            . ($on ? ' aria-current="true"' : '') . ' title="' . h($label) . '" aria-label="' . h($label) . ' colours"></a>';
    }
    return $html . '</nav>';
}
