/**
 * Navigation tab
 */
readyState_complete(() => {
    const navTabLists = document.querySelectorAll('[tutor-option-tabs]');
    const navTabItems = document.querySelectorAll('[tutor-option-tabs] li > a');
    const navPages = document.querySelectorAll('.tutor-option-nav-page');

    if (!navTabLists.length) {
        return;
    }

    const loadNavItem = document.querySelector('[tutor-option-tabs] li > a.is-active');
    if (null !== loadNavItem) {
        document.title = loadNavItem.querySelector('[tutor-option-label]').innerText + ' < ' + _tutorobject.site_title;
    }

    const tabPage = new URL(window.location).searchParams.get('tab_page');
    if (tabPage) {
        document.body.classList.add(tabPage);
    }

    navTabLists.forEach((list) => {
        list.addEventListener('click', (e) => {
            const dataTab = e.target.parentElement.dataset.tab || e.target.dataset.tab;
            const pageSlug = e.target.parentElement.dataset.page || e.target.dataset.page;

            if (dataTab) {
                document.title = e.target.innerText + ' < ' + _tutorobject.site_title;

                navTabItems.forEach((item) => {
                    item.classList.remove('is-active');
                    document.body.classList.remove(item.dataset.tab);
                });
                document.body.classList.add(dataTab);
                const activeItem = e.target.dataset.tab ? e.target : e.target.parentElement;
                activeItem.classList.add('is-active');

                navPages.forEach((content) => {
                    content.classList.remove('is-active');
                });
                document.querySelector(`#${dataTab}`).classList.add('is-active');

                const url = new URL(window.location);
                const params = new URLSearchParams({ page: pageSlug, tab_page: dataTab });
                window.history.pushState({}, '', `${url.origin + url.pathname}?${params.toString()}`);

                const loadingSpinner = document.getElementById(dataTab).querySelector('.loading-spinner');
                if (loadingSpinner) {
                    loadingSpinner.remove();
                }

                if (dataTab === 'tutor_certificate') {
                    document.querySelectorAll('#tutor-settings-tab-certificate_list .tutor-pagination a').forEach((link) => {
                        const url = new URL(link.href);
                        url.searchParams.set('tab_page', dataTab);
                        link.href = url.toString();
                    });
                }
            }
        });
    });
});
