@push('scripts')
    <script>
        // One tooltip at a time on the sheet, shown on hover and removed as soon as the pointer leaves its cell:
        // each cell names the student (and the class date and mark), each date its activities.
        document.querySelectorAll('[data-sheet-tooltips]').forEach((sheet) => {
            let activeCell = null;
            let activeTip = null;
            const hide = () => {
                activeTip?.dispose();
                activeTip = null;
                activeCell = null;
            };

            sheet.addEventListener('mouseover', (event) => {
                const cell = event.target.closest('[data-tip]');

                if (cell === activeCell) {
                    return;
                }

                hide();

                if (cell && sheet.contains(cell)) {
                    activeCell = cell;
                    activeTip = new bootstrap.Tooltip(cell, { title: cell.dataset.tip, trigger: 'manual', container: 'body', animation: false });
                    activeTip.show();
                }
            });
            sheet.addEventListener('mouseleave', hide);
            window.addEventListener('scroll', hide, { passive: true });
        });
    </script>
@endpush
