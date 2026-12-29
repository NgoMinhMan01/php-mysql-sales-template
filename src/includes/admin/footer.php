<?php if (!empty($wmsHasShell)): ?>
        </main>
        <footer class="wms-footer d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div>Hệ thống quản lý kho hàng — Sinh viên thực hiện: <strong>Ngô Minh Mẫn</strong> (MSSV: 110123137)</div>
            <div>Lớp DA23TTC • Trường Kỹ thuật và Công nghệ — ĐH Trà Vinh</div>
        </footer>
    </div>
</div>
<script>
function toggleWmsSidebar() {
    document.getElementById('wmsSidebar')?.classList.toggle('open');
    document.getElementById('wmsBackdrop')?.classList.toggle('open');
}
</script>
<?php endif; ?>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>