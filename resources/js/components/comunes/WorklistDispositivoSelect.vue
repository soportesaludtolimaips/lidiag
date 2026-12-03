<template>
    <div class="form-group">
        <label class="control-label font-weight-bold" :for="inputId">
            {{ label }}
            <span v-if="required" class="text-danger">*</span>
        </label>

        <div v-if="loading" class="py-2 text-muted">
            <i class="fa fa-spinner fa-spin mr-1"></i> {{ loadingMessage }}
        </div>

        <select
            v-else-if="dispositivos.length > 0"
            :id="inputId"
            :value="modelValue"
            class="form-control"
            :required="required"
            @change="$emit('update:modelValue', $event.target.value)"
        >
            <option value="" disabled>{{ selectPlaceholder }}</option>
            <option v-for="disp in dispositivos" :key="disp.aet" :value="disp.aet">
                {{ disp.nombre }}
            </option>
        </select>

        <div v-else>
            <input
                :id="inputId"
                type="text"
                :value="modelValue"
                class="form-control"
                :placeholder="manualPlaceholder"
                :required="required"
                @input="$emit('update:modelValue', $event.target.value)"
            />
            <small class="text-warning d-block mt-1">
                <i class="fa fa-exclamation-triangle mr-1"></i>
                {{ emptyMessage }}
            </small>
        </div>
    </div>
</template>

<script setup>
/**
 * Combo centralizado reutilizable para seleccionar el dispositivo/consola de Modality Worklist,
 * con estado de carga y entrada manual de AE Title cuando no existen equipos registrados.
 *
 * @author Jhon Javer Lozano Arce
 * @date 2026-12-03
 */
defineProps({
    modelValue: {
        type: String,
        default: "",
    },
    dispositivos: {
        type: Array,
        default: () => [],
    },
    loading: {
        type: Boolean,
        default: false,
    },
    inputId: {
        type: String,
        default: "wl_dispositivo_sel",
    },
    label: {
        type: String,
        default: "Dispositivo de Destino",
    },
    selectPlaceholder: {
        type: String,
        default: "-- Seleccione Dispositivo --",
    },
    manualPlaceholder: {
        type: String,
        default: "AE Title del equipo",
    },
    loadingMessage: {
        type: String,
        default: "Cargando dispositivos configurados...",
    },
    emptyMessage: {
        type: String,
        default:
            "No hay equipos activos registrados en esta sede. Ingrese el AE Title manualmente.",
    },
    required: {
        type: Boolean,
        default: true,
    },
});

defineEmits(["update:modelValue"]);
</script>
