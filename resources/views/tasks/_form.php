<div class="form-grid">
    <div class="form-field form-field-wide"><label for="title">Title <span aria-hidden="true">*</span></label><input id="title" name="title" maxlength="180" required value="<?= h($task['title'] ?? '') ?>"></div>
    <div class="form-field form-field-wide"><label for="description">Description</label><textarea id="description" name="description" maxlength="10000" rows="5"><?= h($task['description'] ?? '') ?></textarea></div>
    <div class="form-field"><label for="status">Status</label><select id="status" name="status"><?php foreach (['todo' => 'To do', 'in_progress' => 'In progress', 'completed' => 'Completed'] as $value => $label): ?><option value="<?= h($value) ?>"<?= ($task['status'] ?? 'todo') === $value ? ' selected' : '' ?>><?= h($label) ?></option><?php endforeach; ?></select></div>
    <div class="form-field"><label for="priority">Priority</label><select id="priority" name="priority"><?php foreach (['low' => 'Low', 'medium' => 'Medium', 'high' => 'High', 'urgent' => 'Urgent'] as $value => $label): ?><option value="<?= h($value) ?>"<?= ($task['priority'] ?? 'medium') === $value ? ' selected' : '' ?>><?= h($label) ?></option><?php endforeach; ?></select></div>
    <div class="form-field"><label for="due_date">Due date</label><input id="due_date" type="date" name="due_date" value="<?= h($task['due_date'] ?? '') ?>"></div>
    <div class="form-field"><label for="category">Category</label><input id="category" name="category" maxlength="80" value="<?= h($task['category'] ?? '') ?>"></div>
</div>
