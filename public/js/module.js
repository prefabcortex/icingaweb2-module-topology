(function (Icinga) {

    "use strict";

    const $ = jQuery;

    /**
     * Loads the scripts of the module when a plan is shown, and those of the edit mode when it starts. So not every
     * page of Icinga Web gets them. ScriptController sends them.
     */
    class Loader extends Icinga.EventListener {
        /**
         * @param {IcingaApp} icinga
         */
        constructor(icinga)
        {
            super(icinga);

            // The scripts that were asked for, by name
            /** @type {Object<string, Promise<unknown>>} */
            this.scripts = {};
            // Draws the plans, see topology.js
            /** @type {?TopologyApp} */
            this.topology = null;

            this.on('rendered', '#main > .container', this.onRendered, this);
        }

        /**
         * @param {JQuery.TriggeredEvent} event
         */
        onRendered(event)
        {
            const self = event.data.self;
            const plan = event.target.querySelector(':scope > .content > .topology-plan');

            Promise.all([plan && self.load('plan'), plan?.dataset.edit && self.load('edit')]).then(() => {
                if (plan && ! self.topology) {
                    self.topology = new (require('topology/topology'))(self.icinga);
                    self.topology.bind($(document));
                }

                if (plan?.dataset.edit && ! self.topology.editor) {
                    self.topology.editor = new (require('topology/editor'))(self.icinga, self.topology);
                    self.topology.editor.bind($(document));
                }

                // Also without a plan: the one that was there is removed
                self.topology?.render(event.target);
            }, () => self.icinga.logger.error('Topology: scripts not loaded'));
        }

        /**
         * @param {string} name "plan" or "edit"
         */
        load(name)
        {
            this.scripts[name] ??= new Promise((resolve, reject) => {
                const script = document.createElement('script');
                script.src = this.icinga.config.baseUrl.replace(/\/$/, '') + '/topology/script/' + name;
                script.onload = resolve;
                script.onerror = () => {
                    // The next plan tries again
                    delete this.scripts[name];
                    reject();
                };
                document.head.append(script);
            });

            return this.scripts[name];
        }
    }

    Icinga.Behaviors = Icinga.Behaviors || {};
    Icinga.Behaviors.Topology = Loader;

})(Icinga);
