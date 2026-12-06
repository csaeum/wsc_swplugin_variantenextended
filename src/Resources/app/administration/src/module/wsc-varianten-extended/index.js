import './page/wsc-varianten-extended-index';
import deDE from './snippet/de-DE.json';
import enGB from './snippet/en-GB.json';
import frFR from './snippet/fr-FR.json';

Shopware.Module.register('wsc-varianten-extended', {
    type: 'plugin',
    name: 'WSCVariantenExtended',
    title: 'wsc-varianten-extended.general.mainMenuItemGeneral',
    description: 'wsc-varianten-extended.general.descriptionTextModule',
    color: '#ff3d58',
    icon: 'regular-cog',

    snippets: {
        'de-DE': deDE,
        'en-GB': enGB,
        'fr-FR': frFR
    },

    routes: {
        index: {
            component: 'wsc-varianten-extended-index',
            path: 'index'
        }
    },

    // Erscheint auf der Einstellungen-Seite in der Gruppe "Erweiterungen" (kein Links-Menü)
    settingsItem: [{
        group: 'plugins',
        to: 'wsc.varianten.extended.index',
        icon: 'regular-cog',
        name: 'wsc-varianten-extended',
        label: 'wsc-varianten-extended.general.mainMenuItemGeneral'
    }]
});
