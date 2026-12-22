import {
  html,
  css,
  LitElement,
} from 'https://cdn.jsdelivr.net/gh/lit/dist@2/core/lit-core.min.js';

export class JourneysTable extends LitElement {
  static properties = {
    journeys: { type: Array, state: true },
    search: { type: String, state: true },
    sort: { type: String, state: true },
    loading: { type: Boolean, state: true },
    total_journeys: { type: Number, state: true },
    search_filter: { type: Object, state: true },
    expanded_list: { type: Object, state: true },
    deleting_id: { type: Number, state: true },
    open_menu_id: { type: Number, state: true },
    draft_sort: { type: String, state: true },
    draft_filter: { type: Object, state: true },
    toast_message: { type: String, state: true },
    toast_journey_id: { type: Number, state: true },
    import_data: { type: Object, state: true },
    error_message: { type: String, state: true },
    importing: { type: Boolean, state: true },
    import_tab: { type: String, state: true },
  };

  constructor() {
    super();

    this.journeys = [{ name: 'loading...' }];
    this.search = '';
    this.sort = '';
    this.search_filter = {};
    this.expanded_list = {};
    this.searchTimeout = null;
    this.deleting_id = null;
    this.open_menu_id = null;
    this.draft_filter = {};
    this.draft_sort = '';
    this.toast_message = '';
    this.toast_journey_id = null;
    this.toast_timeout = null;
    this.error_message = '';
    this.importing = false;
    this.import_tab = 'preset';
    this.presets = window.journeys_table.presets || [];

    // Grabs the translations we localized in the PHP file
    this.translations = window.SHAREDFUNCTIONS.escapeObject(
      window.journeys_table.translations,
    );
    this.fields = window.SHAREDFUNCTIONS.escapeObject(
      window.journeys_table.fields,
    );
    this.category_options = window.journeys_table.category_options;
    this.role_options = window.journeys_table.role_options;

    this.getJourneys();

    window.addEventListener('resize', (e) => {
      this.shadowRoot?.querySelector('#filter-sheet')?.dispatchEvent(new Event('close'));
      this.shadowRoot?.querySelector('#actions-sheet')?.dispatchEvent(new Event('close'));
    })
  }

  async getJourneys(search = '', sort = '', filter = {}) {
    this.loading = true;
    let searchParameters = {
        sort: sort,
        text: search,
    }
    for (const key in filter) {
      let value = filter[key];
      if (Array.isArray(value)) {
        value = [];
        for (const item of filter[key]) {
          if (typeof item === 'string' && item.charAt(0) !== '-') {
            value.push(item);
          }
        }
      }
      if (value !== '' && value.length > 0) {
          searchParameters[key] = value;
      }
    }

    const queryParams = new URLSearchParams({
        limit: 500,
        ...searchParameters
    });

    let response = await fetch(window.journeys_table.rest_endpoint + `journeys?${queryParams.toString()}`, {
      method: 'GET',
      headers: {
        'Content-Type': 'application/json',
        'X-WP-Nonce': window.wpApiShare.nonce,
      },
    }).then((res) => res.json());

    this.loading = false;
    this.journeys = response.journeys || [];
    this.total_journeys = response.total_journeys || 0;
  }

  search_text(e) {
    clearTimeout(this.searchTimeout);
    if (e.inputType === 'insertText') {
      this.searchTimeout = setTimeout(() => {
        this.search = this.shadowRoot.querySelector('#search-journeys').value;
        this.getJourneys(this.search, this.sort, this.search_filter);
      }, 600);
    } else {
        this.search = this.shadowRoot.querySelector('#search-journeys').value;
        this.getJourneys(this.search, this.sort, this.search_filter);
    }
  }

  clear_search() {
    this.search = '';
    this.shadowRoot.querySelector('#search-journeys').value = '';
    this.getJourneys(this.search, this.sort, this.search_filter);
  }

  sort_column(e) {
    let id = e.target.id;
    let sort = e.target.id;
    if (this.sort === sort) {
      sort = sort.includes('-') ? sort.replace('-', '') : '-' + sort;
    }
    this.getJourneys(this.search, sort, this.search_filter);

    this.shadowRoot
      .querySelectorAll('.grid-th')
      .forEach((th) => th.classList.remove('sorting_asc', 'sorting_desc'));
    this.shadowRoot
      .querySelector('#' + id)
      .classList.add(sort.includes('-') ? 'sorting_desc' : 'sorting_asc');

    this.sort = sort;
  }

  filter_column(column, value, e) {
    this.search_filter = {
      ...this.search_filter,
      [column]: value,
    };
    this.getJourneys(this.search, this.sort, this.search_filter);
  }

  getOrderedFields() {
    const fieldList = ['Name', 'Category', 'Stages', 'Applies to Roles', 'Last Modified'];
    const fields = window.journeys_table.fields;
    let orderedFields = [];

    fieldList.forEach(name => {
      const key = Object.keys(fields).find(k => fields[k].name === name);
      if (key && fields[key].hidden !== true) {
        orderedFields.push(key);
      }
    });

    return orderedFields;
  }

  set_error(error) {
    const el = this.shadowRoot?.querySelector('#json-upload');
    if (el) {
      if (error) {
        el.setAttribute('error', error);
      } else {
        el.removeAttribute('error');
      }
    }
  }

  run_create() {
    window.location.href = window.journeys_table.base_url + 'new/';
  }

  run_import(e) {
    e.stopPropagation();
    const dialog = this.shadowRoot.querySelector('#import-dialog');
    if (dialog) {
      dialog.dispatchEvent(new Event('open'));
    }

  }

  cancelImport(e) {
    if (e?.type !== 'close') {
      if (e) e.stopPropagation();
      const dialog = this.shadowRoot.querySelector('#import-dialog');
      if (dialog) {
        dialog.dispatchEvent(new Event('close'));
      }
      return;
    }

    this.import_data = null;
    this.import_tab = 'preset';
    this.error_message = '';
    this.set_error('');

    const uploader = this.shadowRoot?.querySelector('#json-upload');
    if (uploader) {
      uploader.value = null;
    }
  }

  async confirmImport(e) {
    e.stopPropagation();

    if (!this.import_data) {
      if (this.import_tab === 'preset') {
        this.error_message = this.translations.select_preset;
      } else {
        const uploader = this.shadowRoot?.querySelector('#json-upload');
        this.error_message = uploader?.error || this.translations.upload_message;
        this.set_error(this.error_message);
      }
      return;
    }

    const validation_error = this.validate_import_data(this.import_data);
    if (validation_error) {
      this.error_message = validation_error;
      this.set_error(validation_error);
      return;
    }

    this.error_message = '';
    this.set_error('');
    this.importing = true;

    try {
      const response = await this.save_journey(this.import_data);
      if (response && response.ok) {
        window.location.reload();
      } else {
        // save_journey sets a specific message when the server returns one;
        // fall back for network errors or unparseable responses.
        if (!this.error_message) {
          this.error_message = this.translations.import_failed;
          this.set_error(this.error_message);
        }
        this.importing = false;
      }
    } catch (error) {
      console.error('Import error:', error);
      this.error_message = this.translations.import_failed;
      if (this.import_tab === 'upload') {
        this.set_error(this.error_message);
      }
      this.importing = false;
    }
  }

  switchImportTab(tab) {
    if (this.import_tab === tab) return;

    this.import_tab = tab;
    this.import_data = null;
    this.error_message = '';
    this.set_error('');

    const uploader = this.shadowRoot?.querySelector('#json-upload');
    if (uploader) {
      uploader.value = null;
    }
  }

  /**
   * Validates the minimal shape of a journey to import.
   * Returns a translated error message, or an empty string if valid.
   */
  validate_import_data(data) {
    if (!data || typeof data !== 'object' || Array.isArray(data)) {
      return this.translations.invalid_journey_shape;
    }
    if (typeof data.name !== 'string' || !data.name.trim()) {
      return this.translations.missing_name;
    }
    if (data.journey_category !== undefined && !Array.isArray(data.journey_category)) {
      return this.translations.invalid_list_field.replace('%s', 'journey_category');
    }
    if (data.stages !== undefined) {
      if (!Array.isArray(data.stages)) {
        return this.translations.invalid_list_field.replace('%s', 'stages');
      }
      for (const stage of data.stages) {
        if (!stage || typeof stage !== 'object' || Array.isArray(stage)) {
          return this.translations.invalid_stage;
        }
        if (stage.links !== undefined && !Array.isArray(stage.links)) {
          return this.translations.invalid_list_field.replace('%s', 'links');
        }
      }
    }
    return '';
  }

  selectPreset(e, preset) {
    e.stopPropagation();
    this.import_data = preset;
    this.error_message = '';
    this.set_error('');
    this.confirmImport(e);
  }

  async save_journey(journeyData) {

    const stage_data = Array.isArray(journeyData.stages) ? journeyData.stages.map((stage) => {

            return {
              ...stage,
              links: Array.isArray(stage.links) ? stage.links
                .map((link) => {
                  return {
                    value: link || '',
                    type: 'resource',
                  };
              }) : [],
            };
          }) : [];

    const payload = {
      ...journeyData,
      stages: stage_data
    };

    try {
        let response = await fetch(window.journeys_table.rest_endpoint + `journeys`, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-WP-Nonce': window.wpApiShare.nonce,
            },
            body: JSON.stringify(payload)
        });

        if (!response.ok) {
          const result = await response.json().catch(() => ({}));
          this.error_message = result.message
            ? `${this.translations.import_failed}: ${result.message}`
            : this.translations.import_failed;
          this.set_error(this.error_message);
        }

        return response;
    } catch (error) {
        console.error("Create Journey Error:", error);
        return null;
    }
  }

  async handleFileChange() {
    this.error_message = '';
    this.set_error('');
    const uploader = this.shadowRoot.querySelector('#json-upload');
    const files = uploader?.getPendingFilesForUpload() || [];
    const file = files[0];

    if (!file) {
      this.import_data = null;
      return;
    }

    try {
      const textContent = await file.text();
      this.import_data = JSON.parse(textContent);
    } catch (error) {
      console.error('Failed to parse JSON', error);
      this.import_data = null;
      this.error_message = this.translations.invalid_json;
      this.set_error(this.error_message);
      return;
    }

    const validation_error = this.validate_import_data(this.import_data);
    if (validation_error) {
      this.import_data = null;
      this.error_message = validation_error;
      this.set_error(validation_error);
    }
  }

  run_edit(e, journey_id) {
    e.stopPropagation();
    window.location.href = window.journeys_table.base_url + journey_id;
  }

  async duplicateJourney(e, journey_id, journey_name = '') {
    e.stopPropagation();
    try {
      const response = await fetch(
        window.journeys_table.rest_endpoint + `journeys/${journey_id}/duplicate`,
        {
          method: 'POST',
          headers: {
            'Content-Type': 'application/json',
            'X-WP-Nonce': window.wpApiShare.nonce,
          },
        }
      );

      if (response.ok) {
        const newJourneyId = await response.json();
        const message = journey_name
          ? (this.translations.journey_duplicated || 'Copy of %s created').replace('%s', () => `"${journey_name}"`)
          : this.translations.journey_duplicated_fallback || 'Journey duplicated';
        this.showToast(message, {
          journeyId: newJourneyId,
        });

        try {
          await this.getJourneys(this.search, this.sort, this.search_filter);
        } catch (error) {
          console.error('Failed to refresh journeys after duplication:', error);
          this.loading = false;
        }
      }
    } catch (error) {
      console.error('Duplicate Journey error:', error);
    }
  }

  deleteJourney(e, journey_id) {
    e.stopPropagation();
    this.deleting_id = journey_id;
    const dialog = this.shadowRoot.querySelector('#delete-dialog');
    if (dialog) {
      dialog.dispatchEvent(new Event('open'));
    }
  }

  cancelDelete() {
    const dialog = this.shadowRoot.querySelector('#delete-dialog');
    if (dialog) {
      dialog.dispatchEvent(new Event('close'));
    }
    this.deleting_id = null;
  }

  async openActionsMenu(e, journeyId) {
    e.stopPropagation();
    const sheet = this.shadowRoot.querySelector('#actions-sheet');
    if (sheet?.isOpen) return; // dt-modal's showModal() throws if already open
    this.open_menu_id = journeyId;
    await this.updateComplete; // content is derived from activeJourney
    sheet?.dispatchEvent(new Event('open'));
  }

  onActionsSheetClose() {
    this.open_menu_id = null;
  }

  closeActionsSheet() {
    this.shadowRoot.querySelector('#actions-sheet')?.dispatchEvent(new Event('close'));
  }

  cloneFilters(filters = {}) {
    const copy = {};
    for (const [key, value] of Object.entries(filters)) {
      copy[key] = Array.isArray(value) ? [...value] : value;
    }
    return copy;
  }

  openFilterSheet() {
    this.draft_sort = this.sort;
    this.draft_filter = this.cloneFilters(this.search_filter);
    this.shadowRoot.querySelector('#filter-sheet')?.dispatchEvent(new Event('open'));
  }

  closeFilterSheet() {
    this.shadowRoot.querySelector('#filter-sheet')?.dispatchEvent(new Event('close'));
  }

  applyMobileFilters() {
    this.sort = this.draft_sort;
    this.search_filter = this.cloneFilters(this.draft_filter);
    this.closeFilterSheet();
    this.getJourneys(this.search, this.sort, this.search_filter)
  }

  clearDraftFilters() {
    this.draft_sort = '';
    this.draft_filter = {};
    this.applyMobileFilters();
  }

  removeFilter(column, valueToRemove) {
    const current = this.search_filter[column] || [];
    const updated = current.filter((item) => item !== valueToRemove);

    this.search_filter = {
      ...this.search_filter,
      [column]: updated,
    };

    if (column === 'journey_category') {
      this.shadowRoot.querySelector('#category-filter')?.reset();
    }
    if (column === 'journey_roles') {
      this.shadowRoot.querySelector('#role-filter')?.reset();
    }

    this.getJourneys(this.search, this.sort, this.search_filter);
  }

  async confirmDelete() {
    if (!this.deleting_id) return false;

    const journey_id = this.deleting_id;
    this.cancelDelete();

    try {
      const response = await fetch(window.journeys_table.rest_endpoint + `journeys/${journey_id}`, {
        method: 'DELETE',
        headers: {
          'Content-Type': 'application/json',
          'X-WP-Nonce': window.wpApiShare.nonce,
        },
      });

      if (!response.ok) {
        let errorData;
        try {
          errorData = await response.json();
        } catch {
          errorData = response.statusText;
        }
        console.error('Delete Journey failed:', errorData);
        return false;
      }

      await this.getJourneys(this.search, this.sort, this.search_filter);
      return true;
    } catch (error) {
      console.error('Delete Journey network error:', error);
      return false;
    }
  }

  openJourney() {
    if (!this.toast_journey_id) return;
    window.location.href = window.journeys_table.base_url + this.toast_journey_id + '/';
  }

  async undoDuplication() {
    if (!this.toast_journey_id) return;
    this.deleting_id = this.toast_journey_id;
    const deleted = await this.confirmDelete();
    if (deleted) {
      this.clearToast();
    }
  }

  handleBackdropClick(e) {
    if (e.target.nodeName === 'DIALOG') {
      e.stopPropagation();
      this.cancelDelete();
      this.cancelImport();
    }
  }

  toggleCell(journey_id, key, e) {
    e.stopPropagation();
    const cell = `${journey_id}-${key}`;
    
    this.expanded_list = {
      ...this.expanded_list,
      [cell]: !this.expanded_list[cell]
    };
  }

  showToast(message, { journeyId = null, duration = 3000 } = {}) {
    clearTimeout(this.toast_timeout);
    this.toast_message = message;
    this.toast_journey_id = journeyId;
    this.toast_timeout = setTimeout(() => {
      this.clearToast();
    }, duration);
  }

  clearToast() {
    clearTimeout(this.toast_timeout);
    this.toast_message = '';
    this.toast_journey_id = null;
  }

  render() {
    const activeJourney = this.journeys.find((j) => j.ID === this.open_menu_id);

    const showingText = (this.translations.showing_x_of_y || '')
        .replace('%1$s', this.journeys.length)
        .replace('%2$s', this.total_journeys);

    const statusContent = this.loading 
        ? html`<img style="height:1em;" src="${window.wpApiShare?.template_dir}/spinner.svg" alt="spinner" />`
        : html`<span style="font-size: 14px;font-weight: normal">${showingText}</span>`;

    const optionMaps = {
      journey_category: this.category_options || [],
      journey_roles: this.role_options || [],
    };

    const activeFilters = [];
    for (const [key, values] of Object.entries(this.search_filter)) {
      if (!Array.isArray(values)) continue;

      for (const val of values) {
        if (typeof val !== 'string' || val.startsWith('-')) continue;

        const match = (optionMaps[key] || []).find((opt) => opt.id === val || opt.value === val);
        activeFilters.push({
          key,
          value: val,
          label: match?.label || val,
        });
      }
    }

    const activeFilterCount = activeFilters.length;
    const hasFilters = activeFilterCount > 0;

    const orderedFields = this.getOrderedFields();
    const gridColumnsStyle = `grid-template-columns: repeat(${orderedFields.length}, minmax(0, 1fr)) max-content;`;
    let noJourneys = !this.loading && !this.search && !hasFilters && this.journeys.length === 0;

    const headerLabels = {
      journey_roles: this.translations.roles || 'Roles',
      last_modified: this.translations.updated || 'Updated',
    };

    return html`
        <div id="title-row">
            <h2 class="journey-header">
              ${this.translations.journeys}
              ${noJourneys ? '' : statusContent}
            </h2>
            ${noJourneys
              ? ''
              : html`
            <div id="create-button">
              <button class="button button-import mobile-hide" @click="${this.run_import}">${this.translations.import_journeys}</button>
              <button class="button" @click="${this.run_create}">${this.translations.create_journey}</button>
            </div>
            ` }
        </div>
        ${noJourneys
          ? html`
              <div id="no-journeys-text" class="no-journeys-text">
                <span>${this.translations.no_journeys}</span>
                <span>${this.translations.no_journeys_desc}</span>
                <div class="button-container">
                  <button class="button" @click="${this.run_create}">${this.translations.create_journey}</button>
                  <button class="button button-import" @click="${this.run_import}">${this.translations.import_journeys}</button>
                </div>
            </div>
            `
          : html`
        <div class="filter-inputs">
          <dt-text id="search-journeys" type="search" placeholder="${this.translations.search}" @input="${e => this.search_text(e)}"></dt-text>
          <dt-multi-select class="mobile-hide" .value="${this.search_filter.journey_category || []}" placeholder="${this.translations.category}" id="category-filter" @change="${(e) => this.filter_column('journey_category', e.detail.newValue, e)}" options="${JSON.stringify(this.category_options)}"></dt-multi-select>
          <dt-multi-select class="mobile-hide" .value="${this.search_filter.journey_roles || []}" placeholder="${this.translations.roles}" id="role-filter" @change="${(e) => this.filter_column('journey_roles', e.detail.newValue, e)}" options="${JSON.stringify(this.role_options)}"></dt-multi-select>
          <button class="mobile-only button filter-button" @click="${this.openFilterSheet}">
          <dt-icon icon="mdi:filter"></dt-icon>
            ${this.translations.active_filters || 'Filters'} ${activeFilterCount > 0 ? html`<span class="filter-badge">${activeFilterCount}</span>` : ''}
          </button>
        </div>
        ${activeFilters.length > 0
          ? html`
              <div class="active-filters mobile-only">
                ${activeFilters.map(
                  (filter) => html`
                    <span class="filter-chip">
                      <span>${filter.label}</span>
                      <button
                        type="button"
                        class="chip-remove"
                        aria-label="Remove ${filter.label} filter"
                        @click="${() => this.removeFilter(filter.key, filter.value)}"
                      >
                        <dt-icon icon="mdi:close"></dt-icon>
                      </button>
                    </span>
                  `
                )}
              </div>
            `
          : ''}
        <br>
        <div class="journeys-table-div" style="overflow: auto;">
          <div id="journeys-table" style="${gridColumnsStyle}" class="grid-table sortable" role="table">
              <div class="grid-header" role="row">
                  ${orderedFields.map((key) => {
                    let field = window.journeys_table.fields[key];
                    return html`<div
                      id="${key}"
                      class="grid-th ${key !== 'name' && key !== 'last_modified' ? 'mobile-hide' : ''}"
                      data-field="${key}"
                      @click="${this.sort_column}"
                      data-type="${field.type}"
                      role="columnheader"
                    >
                      ${headerLabels[key] || field.name}
                    </div>`;
                  })}
                  <div class="grid-th actions-header desktop-only" role="columnheader">Actions</div>
              </div>

              ${
                this.journeys.length
                  ? this.journeys.map(
                      (journey) => html`
                        <div
                          class="grid-row journey-row"
                          data-journey="${journey.ID}"
                          @click="${(e) => this.run_edit(e, journey.ID)}"
                          role="row"
                        >
                        <div class="journey-data">
                          ${orderedFields.map((key) => {
                              let field = window.journeys_table.fields[key];

                              let value = journey[key] !== undefined ? journey[key] : '';

                              let cellContent = '';

                              const hasCategory = Array.isArray(journey.journey_category) && journey.journey_category.length > 0;

                              if (field.type === 'date') {
                                let lastModified = value.timestamp;
                                let daysAgo = lastModified ? Math.floor((new Date()/1000 - new Date(lastModified)) / (60 * 60 * 24)) : null;
                                let daysAgoText = '';
                                if (daysAgo >= 365) {
                                  daysAgoText = `${Math.floor(daysAgo / 365)} years ago`;
                                } else if (daysAgo >= 30) {
                                  daysAgoText = `${Math.floor(daysAgo / 30)} months ago`;
                                } else if (daysAgo >= 7) {
                                  daysAgoText = `${Math.floor(daysAgo / 7)} weeks ago`;
                                } else if (daysAgo >= 2) {
                                    daysAgoText = daysAgo !== null ? `${daysAgo} days ago` : '';
                                } else if (daysAgo === 1) {
                                  daysAgoText = 'Yesterday';
                                } else {
                                  daysAgoText = 'Today';
                                }
                                cellContent = daysAgoText;
                              }
                              else if (['key_select'].includes(field.type)) {
                                cellContent = value.label;
                              }
                              else if (['connection'].includes(field.type) && value) {
                                cellContent = value.length;
                              }
                              else if (['multi_select', 'tags'].includes(field.type) && value) {
                                const cell = `${journey.ID}-${key}`;
                                const isExpanded = this.expanded_list[cell];
                                if (isExpanded) {
                                  cellContent = html`
                                    ${value.map(item => html`<div>${item}</div>`)}
                                    <button class="text-button" style="font-size: 0.9em;" @click="${(e) => this.toggleCell(journey.ID, key, e)}">
                                      - Show less
                                    </button>
                                  `;
                                }
                                else {
                                  let hoverString = '';
                                  if (value.length > 2) {
                                    for (let i = 2; i < value.length; i++) {
                                      if (i === value.length - 1) {
                                        hoverString += value[i];
                                        break;
                                      }
                                      hoverString += value[i] + '\n';
                                    }
                                    cellContent = html`
                                      <span>${value[0]}, ${value[1]}, </span>
                                      <button class="text-button" style="font-size: 0.9em;" title=${hoverString} @click="${(e) => this.toggleCell(journey.ID, key, e)}">
                                      +${value.length - 2} more
                                      </button>
                                    `;
                                  } else if (value.length === 2) {
                                    cellContent = `${value[0]}, ${value[1]}`;
                                  } else {
                                    cellContent = value[0] || '';
                                  }
                                }
                              }
                              else {
                                cellContent = value;
                              }

                              if (field.name === 'Stages') {
                                let count = parseInt(cellContent) || 0;
                                const template = count === 1 ? this.translations.stage_count : this.translations.stages_count;
                                cellContent = (template || '').replace('%s', count);
                              } else if (field.name === 'Name') {
                                // bold the text for the name field
                                cellContent = html`<strong>${cellContent}</strong>`;
                              }

                              let isEmpty = (value === undefined || value === null || value === '') || (Array.isArray(value) && value.length === 0);
                            
                              let lineBreak = key === 'journey_roles' ? html`<div class="mobile-break"></div>` : '';

                              let mobilePrefix = '';

                              if (key === 'stages' && hasCategory) {
                                mobilePrefix = html`<span class="mobile-only">· </span>`;
                              } else if (key === 'last_modified' && cellContent) {
                                const updatedLabel = this.translations.updated || 'Updated';
                                mobilePrefix = html`<span class="mobile-only">${updatedLabel} </span>`;
                              }

                              return html`
                              ${lineBreak}
                              <div class="grid-td field-${key}" data-empty="${isEmpty}" role="cell">
                                <span class="cell-data">${mobilePrefix}${cellContent}</span>
                              </div>
                              `;
                            })
                          }
                        </div>
                          <div class="grid-td journey-actions">
                            <button class="icon-btn mobile-actions" @click="${(e) => this.openActionsMenu(e, journey.ID)}">
                              <dt-icon icon="mdi:dots-vertical"></dt-icon>
                            </button>

                            <button class="icon-btn desktop-only" @click="${(e) => this.run_edit(e, journey.ID)}"><dt-icon icon="mdi:edit"></dt-icon></button>
                            <button class="icon-btn desktop-only" @click="${(e) => this.duplicateJourney(e, journey.ID, journey.name)}"><dt-icon icon="mdi:content-duplicate"></dt-icon></button>
                            <button class="icon-btn desktop-only" @click="${(e) => this.deleteJourney(e, journey.ID)}"><dt-icon icon="mdi:delete"></dt-icon></button>
                          </div>
                        </div>
                      `
                    )
                  : html`<div class="grid-row"><div class="grid-td" style="grid-column: 1 / -1">No journeys found.</div></div>`
              }
          </div>
        </div>
        <div
          id="toast"
          class="toast"
          role="status"
          aria-live="polite"
          data-state="${this.toast_message ? 'visible' : 'empty'}"
        >
          ${this.toast_message
            ? html`
                <span>${this.toast_message}</span>
                <button
                  type="button"
                  class="toast-btn"
                  aria-label="${this.translations.open}"
                  @click="${this.openJourney}"
                >
                  ${this.translations.open || 'Open'}
                </button>
                <button
                  type="button"
                  class="toast-btn"
                  aria-label="${this.translations.undo}"
                  @click="${this.undoDuplication}"
                >
                  ${this.translations.undo || 'Undo'}
                </button>
              `
            : ''}
        </div>
          <dt-modal
          id="actions-sheet"
          class="actions-sheet"
          bottom
          hidebutton
          title="${activeJourney?.name || ''}"
          @close="${this.onActionsSheetClose}"
        >
          ${activeJourney
            ? html`
                <div slot="content" class="sheet-content">
                  <button
                    class="sheet-item"
                    @click="${(e) => {
                      const id = activeJourney.ID;
                      this.closeActionsSheet();
                      this.run_edit(e, id);
                    }}"
                  >
                    <dt-icon icon="mdi:open-in-new"></dt-icon>
                    <span>${this.translations.open || 'Open'}</span>
                  </button>

                  <button
                    class="sheet-item"
                    @click="${(e) => {
                      const id = activeJourney.ID;
                      this.closeActionsSheet();
                      this.duplicateJourney(e, id, activeJourney.name);
                    }}"
                  >
                    <dt-icon icon="mdi:content-duplicate"></dt-icon>
                    <span>${this.translations.duplicate || 'Duplicate'}</span>
                  </button>
                </div>

                <div slot="footer-content" class="sheet-danger-zone">
                    <button
                      class="sheet-item sheet-delete"
                      @click="${(e) => {
                        const id = activeJourney.ID;
                        this.closeActionsSheet();
                        this.deleteJourney(e, id);
                      }}"
                    >
                      <dt-icon icon="mdi:delete"></dt-icon>
                      <span>${this.translations.delete_journey || 'Delete Journey?'}</span>
                    </button>
                  </div>
              `
            : ''}
        </dt-modal>

        <dt-modal
          id="filter-sheet"
          class="filter-sheet"
          bottom
          hidebutton
          title="${this.translations.filter_title || 'Filter'}"
        >
          <div slot="content" class="sheet-content">
            <div class="scrollable-content">
              <div class="filter-group">
                <div class="filter-title">${this.translations.sort_by || 'Sort by'}</div>
                <ul class="sort-list">
                  ${orderedFields
                    .filter((key) => ['name', 'last_modified'].includes(key))
                    .map((key) => {
                      const field = window.journeys_table.fields[key];
                      const isAscSelected = this.draft_sort === key;
                      const isDescSelected = this.draft_sort === '-' + key;
                      const name_or_date = key === 'name' ? 'name' : 'date';

                      return html`
                        <li>
                          <button
                            type="button"
                            class="sort-option ${isAscSelected ? 'selected' : ''}"
                            aria-pressed="${isAscSelected}"
                            @click="${() => {
                              this.draft_sort = key;
                            }}"
                          >
                            <span>${field.label || field.name} (${name_or_date === 'name' ? this.translations.a_to_z || 'A-Z' : this.translations.oldest_first || 'Oldest First'})</span>
                            ${isAscSelected ? html`<dt-icon icon="mdi:check"></dt-icon>` : ''}
                          </button>
                        </li>
                        <li>
                          <button
                            type="button"
                            class="sort-option ${isDescSelected ? 'selected' : ''}"
                            aria-pressed="${isDescSelected}"
                            @click="${() => {
                              this.draft_sort = '-' + key;
                            }}"
                          >
                            <span>${field.label || field.name} (${name_or_date === 'name' ? this.translations.z_to_a || 'Z-A' : this.translations.newest_first || 'Newest First'})</span>
                            ${isDescSelected ? html`<dt-icon icon="mdi:check"></dt-icon>` : ''}
                          </button>
                        </li>
                      `;
                    })}
                </ul>
              </div>

              <div class="filter-group">
                <div class="filter-title">${this.translations.category || 'Category'}</div>
                <dt-multi-select-button-group
                  placeholder="${this.translations.category || 'Category'}"
                  id="mobile-category-filter"
                  .value="${this.draft_filter.journey_category || []}"
                  @change="${(e) => {
                    this.draft_filter = { ...this.draft_filter, journey_category: e.detail.newValue };
                  }}"
                  options="${JSON.stringify(this.category_options)}"
                ></dt-multi-select-button-group>
              </div>

              <div class="filter-group">
                <div class="filter-title">${this.translations.roles || 'Roles'}</div>
                <dt-multi-select-button-group
                  placeholder="${this.translations.roles || 'Roles'}"
                  id="mobile-role-filter"
                  .value="${this.draft_filter.journey_roles || []}"
                  @change="${(e) => {
                    this.draft_filter = { ...this.draft_filter, journey_roles: e.detail.newValue };
                  }}"
                  options="${JSON.stringify(this.role_options)}"
                ></dt-multi-select-button-group>
              </div>
            </div>
          </div>

          <div slot="footer-content" class="sheet-danger-zone">
            <button class="sheet-item" @click="${this.applyMobileFilters}">
              <dt-icon icon="mdi:filter"></dt-icon>
              <span>${this.translations.apply_filters || 'Apply filters'}</span>
            </button>
            <button class="sheet-item" @click="${this.clearDraftFilters}">
              <dt-icon icon="mdi:filter-remove"></dt-icon>
              <span>${this.translations.clear_filters || 'Clear filters'}</span>
            </button>
          </div>
        </dt-modal>
        <dt-modal 
          title="${this.translations.delete_journey}"
          id="delete-dialog" 
          class="delete-dialog" 
          hideButton="true"
          @click="${this.handleBackdropClick}"
          closebutton
          submitbutton
          hideHeader
        >
          <div slot="content" class="dialog-content">
            ${this.translations.delete_confirmation}
          </div>
          <button slot="submit-button" class="button button-delete" @click="${this.confirmDelete}">
            ${this.translations.delete}
          </button>
        </dt-modal>
        `
        }
        <dt-modal 
          id="import-dialog" 
          class="import-dialog"
          hideButton="true"
          @click="${this.handleBackdropClick}"
          @close="${this.cancelImport}"
          closebutton
          submitbutton
          hideHeader
        >
          <div slot="content" class="dialog-content">
            <h3 class="dialog-title">${this.translations.import_journeys}</h3>

            <ul class="available-list" ?hidden="${this.import_tab !== 'preset'}">
              ${this.presets.length > 0
                ? this.presets.map((preset) => {
                    const subtitle = preset.subtitle || preset.description || '';
                    const categories = Array.isArray(preset.journey_category) ? preset.journey_category : [];
                    return html`
                      <li>
                        <span class="journey-info">
                          <span class="journey-name">${preset.name}</span>
                          ${subtitle ? html`
                            <span class="journey-subtitle">${subtitle}</span>
                          ` : ''}
                          ${categories.length > 0 ? html`
                            <span class="journey-categories">
                              ${categories.map((cat) => html`
                                <span class="tag-badge">${cat?.value || cat}</span>
                              `)}
                            </span>
                          ` : ''}
                        </span>
                        <button
                          type="button"
                          class="button tiny"
                          ?disabled="${this.importing}"
                          @click="${(e) => this.selectPreset(e, preset)}"
                        >
                          ${this.translations.import}
                        </button>
                      </li>
                    `;
                  })
                : html`<li>${this.translations.no_preset_journeys || 'No preset journeys available.'}</li>`
              }
            </ul>

            <div ?hidden="${this.import_tab !== 'upload'}">
              <dt-file-upload 
                id="json-upload"
                auto-upload="false"
                accepted-file-types='[".json", "application/json"]'
                max-files="1"
                @click="${() => { this.error_message = ''; }}"
                @drop="${() => { this.error_message = ''; }}"
                @change="${this.handleFileChange}">
              </dt-file-upload>
            </div>

            ${this.import_tab === 'preset' && this.error_message ? html`
              <div class="error-container">
                <dt-icon icon="mdi:alert-circle" class="alert"></dt-icon>
                <span class="error-text">${this.error_message}</span>
              </div>
            ` : ''}

            ${this.import_tab === 'upload' && this.import_data ? html`
              <div id="file-content">
                <h2 class="preview-title">${this.import_data['name']}</h2>
                ${Array.isArray(this.import_data['stages']) ? html `<div class="preview-stages">${this.translations.stages}: ${this.import_data['stages'].length}</div>` : ''}
                ${this.import_data['description'] ? html `<p>${this.import_data['description']}</p>` : ''}
                ${Array.isArray(this.import_data['journey_category']) ? html `<div>${this.translations.categories}: ${this.import_data['journey_category'].join(', ')}</div>` : ''}
              </div>
            ` : ''}
          </div>
          <button
            slot="submit-button"
            class="button" type="button"
            @click="${this.confirmImport}"
            ?disabled="${Boolean(this.error_message) || this.importing}"
            ?hidden="${this.import_tab === 'preset'}">
            ${this.translations.confirm}
          </button>
          <button
            slot="submit-button"
            class="button button-import"
            type="button"
            @click="${() => this.switchImportTab('upload')}"
            ?hidden="${this.import_tab === 'upload'}"
          >
            ${this.translations.upload_json}
          </button>
        </dt-modal>
    `;
  }
  
  static get styles() {
    return [
      css`
        .grid-table {
          font-family: arial, sans-serif;
          display: grid;
          width: 100%;
          min-width: 600px;
        }

        .grid-header,
        .grid-row {
          display: grid;
          grid-template-columns: subgrid;
          grid-column: 1 / -1;
        }

        .grid-row:nth-child(odd) {
          background-color: #eee;
        }
        .grid-row:hover {
          background-color: #ddd;
          cursor: pointer;
        }

        .grid-th, .grid-td {
          padding: 0.75rem;
          display: flex;
          align-items: center;
          overflow-wrap: anywhere;
        }

        .grid-th {
          font-weight: bold;
          text-align: left;
        }

        .sortable .grid-th { 
          background-repeat: no-repeat; 
          background-position: right 0.5rem center; 
          padding-right: 2rem; 
          background-image: var(--sort-both); 
          cursor: pointer; 
        }
        [hidden] { display: none !important; }

        /* Include the same exact CSS block from your journeys-table here */
        table { font-family: arial, sans-serif; border-collapse: collapse; table-layout: auto; width: 100%; }
        td, th { border-block: 1px solid #dddddd; text-align: left; padding: .5em; }
        tr { border-inline: 1px solid #dddddd; }
        tr:nth-child(odd) { background-color: #eee; }
        .sortable th { background-repeat: no-repeat; background-position: center right; padding-right: 1.5rem; background-image: var(--sort-both); cursor: pointer; }
        .sortable .sorting_desc { background-image: var(--sort-desc); }
        .sortable .sorting_asc { background-image: var(--sort-asc); }

        .mobile-only {
          display: none;
        }

        .mobile-actions {
          display: none;
        }

        .journey-actions {
          justify-content: flex-start;
          gap: 0.5rem;
        }

        .journey-data {
          display: contents;
        }

        #title-row { display: flex; justify-content: space-between; column-gap: 1em; }
        .journey-header { margin-block-start: 0em; margin-block-end: 0.5em; }
        button { padding: 0.4em 0.75em; border-radius: 5px; background-color: #3f729b; color: #fefefe; border: 1px solid transparent; cursor: pointer; }
        input { padding: 0 8px; line-height: 2; min-height: 30px; border-radius: 4px; border: 1px solid #8c8f94; }
        
        .text-button {
          background: none;
          border: none;
          padding: 0;
          margin: 0;
          font: inherit;
          color: #3f729b;
          cursor: pointer;
          outline: none;
        }
        .text-button:hover {
          text-decoration: underline;
        }

        .button {
          padding: 0.4em 0.75em;
          border-radius: 5px;
          border: 1px solid transparent;
          cursor: pointer;
          background-color: #3f729b;
          color: #fefefe;
          margin: 0;
          font-size: 1rem;
        }
        .button:hover {
          background-color: #2a4d6b;
        }
        .button.tiny {
          font-size: 0.75rem;
          padding: 0.45em 0.85em;
          flex-shrink: 0;
        }

        .button-container {
          display: flex;
          gap: 1rem;
          margin-top: 1rem;
        }
        .button-import {
          background-color: #ffffff;
          color: #000000;
          border-color: #cccccc;
        }
        .button-import:hover {
          background-color: #f0f0f0;
          color: #000000;
        }
        .icon-btn {
          background-color: transparent;
          border: none;
          cursor: pointer;
          height: 1.5em;
          padding: 0px 0.3em;
          color: #3f729b;
          transform: scale(1.2);
        }

        .filter-inputs {
          display: flex;
          flex-wrap: wrap;
          gap: 1em;
          margin-top: 1em;
        }

        .no-journeys-text {
          display: flex;
          flex-direction: column;
          align-items: center;
          justify-content: center;
        }

        .dialog-content {
          padding: 1.5rem;
          color: #555555;
        }

        .dialog-actions {
          display: flex;
          gap: 0.5rem;
          padding-block-start: 1rem;
        }

        .button-delete {
          background-color: #ffffff;
          color: #ff0000;
          border: 1px solid #cccccc;
        }
        .button-delete:hover {
          background-color: #f0f0f0;
          color: #ff0000;
        }
        .mobile-break {
          display: none;
        }

        .toast {
          display: flex;
          align-items: center;
          gap: 0.75rem;
          width: max-content;
          max-width: min(60ch, calc(100vw - 2rem));
          position: fixed;
          bottom: 2rem;
          left: 50%;
          transform: translateX(-50%);
          z-index: 1000;
          margin: 0;
          padding: 1rem;
          background-color: #1e293b;
          color: #ffffff;
          border-radius: 6px;
          box-shadow: 0 4px 12px rgba(0, 0, 0, 0.15);
          box-sizing: border-box;
          transition:
            opacity 300ms ease 200ms,
            transform 500ms cubic-bezier(0.5, 0.05, 0.2, 1.5) 200ms;

          &[data-state='empty'] {
            opacity: 0;
            transform: translate(-50%, 0.25em);
            transition: none;
            padding: 0;
            pointer-events: none;
            z-index: -1;
          }
        }

        .toast-btn {
          background: none;
          border: none;
          padding: 0.2rem 0.4rem;
          color: #93c5fd;
          font-weight: 600;
          cursor: pointer;
        }

        .toast-btn:hover {
          text-decoration: underline;
        }

        @media screen and (max-width: 48em) {
          .mobile-hide {
            display: none;
          }

          .mobile-actions {
            display: inline;
          }

          .desktop-only {
            display: none;
          }

          .journey-actions {
            position: relative;
            justify-content: flex-end;
            align-items: center;
          }

          .icon-btn {
            transform: scale(2);
            padding: 0.3em 0.5em;
          }

          .sheet-content {
            display: flex;
            flex-direction: column;
            min-width: calc(100vw - 2rem);
            padding-block: 0.5rem;
            max-height: 75dvh;
            box-sizing: border-box;
            overflow: hidden;
          }
          .filter-sheet .sheet-content {
            max-height: calc(70dvh - 5rem);
          }
          .sheet-actions { padding: 0.5rem 0; }
          .sheet-danger-zone {
            flex: 1 1 auto;
            display: flex;
            flex-direction: row;
          }

          .sheet-filter-actions {
            display: flex;
            padding: 8px 0 0;
            flex-direction: row;
          }

          .sheet-item {
            display: flex;
            align-items: center;
            gap: 14px;
            width: 100%;
            padding: 14px 20px;
            background: none;
            border: none;
            border-radius: 0;
            color: #1e293b;
            font-size: 15px;
            text-align: left;
            cursor: pointer;
          }

          .sheet-item:active,
          .sheet-item:hover {
            background-color: #f1f5f9;
          }

          .sheet-item dt-icon {
            font-size: 20px;
            color: #475569;
          }

          .sheet-delete,
          .sheet-delete dt-icon {
            color: #d93025;
          }
        }

        @media screen and (max-width: 39.9375em) {
          .grid-table {
            min-width: unset;
          }

          .grid-header {
            display: none;
          }

          .grid-row.journey-row {
            display: flex;
            justify-content: space-between;
            margin-bottom: 16px;
            border: 1px solid #cbd5e1;
            border-radius: 8px;
            padding: 12px;
            background-color: #ffffff;
          }

          .journey-data {
            display: flex;
            flex-wrap: wrap;
            column-gap: 6px;
            align-items: center;
          }

          .journey-data .grid-td { padding: 0; border: none; }
          .mobile-label { display: none !important; }

          .mobile-break {
            display: flex;
            flex-basis: 100%; height: 0;
          }

          .grid-td[data-empty="true"] { display: none !important; }

          .field-name {
            width: 100%;
            font-weight: 700;
            margin-bottom: 6px;
          }

          .field-journey_category, .field-stages, .field-journey_roles{
            margin-bottom: 6px;
            color: #5f6368;
            font-size: .8rem;
          }

          .field-last_modified {
            margin-bottom: 6px;
            color: #5f6368;
            font-size: .8rem;
            width: 100%;
          }

          .field-journey_category:not([data-empty="true"]) .cell-data {
            background-color: #f1f3f4;
            color: #3c4043;
            padding: 3px 10px;
            border-radius: 12px;
          }

          .mobile-only {
            display: inline;
          }

          .mobile-hide {
            display: none;
          }

          .sheet-content {
            display: flex;
            flex-direction: column;
            min-width: calc(100vw - 2rem);
            padding-block: 0.5rem;
            max-height: 75dvh;
            box-sizing: border-box;
            overflow: hidden;
          }
          .filter-sheet .sheet-content {
            max-height: calc(70dvh - 5rem);
          }
          .sheet-actions { padding: 0.5rem 0; }
          .sheet-danger-zone {
            flex: 1 1 auto;
            display: flex;
            flex-direction: row;
          }

          .sheet-filter-actions {
            display: flex;
            padding: 8px 0 0;
            flex-direction: row;
          }

          .sheet-item {
            display: flex;
            align-items: center;
            gap: 14px;
            width: 100%;
            padding: 14px 20px;
            background: none;
            border: none;
            border-radius: 0;
            color: #1e293b;
            font-size: 15px;
            text-align: left;
            cursor: pointer;
          }

          .sheet-item:active,
          .sheet-item:hover {
            background-color: #f1f5f9;
          }

          .sheet-item dt-icon {
            font-size: 20px;
            color: #475569;
          }

          .sheet-delete,
          .sheet-delete dt-icon {
            color: #d93025;
          }

          .scrollable-content {
            flex: 1 1 auto;
            min-height: 0;
            overflow-y: auto;
          }

          .filter-title {
            font-weight: bold;
          }

          .filter-group {
            margin-bottom: 1rem;
          }

          .filter-button {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            background-color: #ffffff;
            color: #3f729b;
            border: 1px solid #3f729b;
            font-weight: bold;
          }

          .filter-button:hover {
            background-color: #f1f5f9;
            color: #3f729b;
          }

          .filter-badge {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-width: 18px;
            height: 18px;
            padding: 0 5px;
            box-sizing: border-box;
            border-radius: 999px;
            background-color: #3f729b;
            color: #ffffff;
            font-size: 12px;
            font-weight: 700;
            line-height: 1;
          }

          .sort-list {
            list-style: none;
            margin: 0;
            padding: 0;
            display: flex;
            flex-direction: column;
          }

          .sort-option {
            display: flex;
            justify-content: space-between;
            align-items: center;
            width: 100%;
            text-align: left;
            padding: 10px 14px;
            background: none;
            border: none;
            border-radius: 6px;
            color: #1e293b;
            font-size: 14px;
            cursor: pointer;
          }

          .sort-option.selected {
            background-color: #e8f0fe;
            color: #3f729b;
            font-weight: 600;
          }

          .sort-item {
            border-bottom: 1px solid #e2e8f0;
          }

          .active-filters {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
            margin-top: 10px;
          }

          .filter-chip {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 4px 10px;
            border-radius: 16px;
            background-color: #e8f0fe;
            color: #3f729b;
            font-size: 13px;
            font-weight: 500;
          }

          .chip-remove {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 0;
            margin: 0;
            background: none;
            border: none;
            color: inherit;
            cursor: pointer;
            line-height: 1;
          }

          .chip-remove:hover {
            opacity: 0.7;
          }

          dt-modal::part(footer) {
            position: sticky;
            bottom: 0;
            background: var(--dt-modal-background-color, #fff);
            flex-direction: row-reverse;
          }
        }

        .error-container {
          display: flex;
          align-items: center;
          margin-top: 1rem;
          max-width: 100%;
          overflow: hidden;
          font-family: var(--font-family);
          font-size: 0.875rem;
          font-weight: 300;
          line-height: 1.2;
          padding: 0.35rem 0.5rem;
          gap: 0.5rem;

          border: solid 1px var(--color-alert);
          background-color: var(--color-alert-container);
          color: var(--color-on-alert-container);
        }

        .error-container .error-text {
          flex: 1;
          min-width: 0;
          overflow-wrap: break-word;
          word-wrap: break-word;
          word-break: break-word;
        }
        
        .preview-title {
          margin-block-end: 0;
        }

        .preview-stages {
          font-style: italic;
        }

        .tag-badge {
          display: inline-block;
          border: 1px solid var(--border-color, #cecece);
          background: var(--surface-1, #fefefe);
          border-radius: 999px;
          padding: 3px 10px;
          font-size: 0.78em;
          color: var(--gray-0, #666);
        }

        .available-list {
          list-style: none;
          margin: 0;
          padding: 0;
          max-height: 280px;
          overflow-y: auto;
        }

        .available-list li {
          display: flex;
          justify-content: space-between;
          align-items: center;
          gap: 12px;
          padding: 8px 0;
          border-bottom: 1px solid var(--surface-2, #f5f5f5);
        }

        .available-list .journey-info {
          display: flex;
          flex-direction: column;
          gap: 4px;
        }

        .available-list .journey-subtitle {
          font-size: 0.8em;
          color: var(--medium-text-color, #666);
        }

        .available-list .journey-categories {
          display: flex;
          flex-wrap: wrap;
          gap: 4px;
        }
      `,
    ];
  }
}

customElements.define('journeys-table', JourneysTable);