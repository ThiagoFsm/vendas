<h5 class="fw-bold mt-4 mb-3" style="color: #495057;">Entrega</h5>
<div class="row g-3 justify-content-center mb-3">
    <div class="col-md-6 text-center">
        <label for="entrega_origem" class="form-label small fw-bold text-muted">Saindo de</label>
        <select class="form-select select-input border-2" id="entrega_origem" name="origem"
                v-model="entrega.origem" style="height: 48px; border-radius: 8px" v-select required>
            <option value="">Selecione</option>
            <option value="Jacy">Jacy</option>
            <option value="Tiradentes">Tiradentes</option>
        </select>
    </div>
    <div class="col-md-6 text-center">
        <label for="entregador_id" class="form-label small fw-bold text-muted">Quem?</label>
        <select class="form-select select-input border-2" id="entregador_id" name="entregador_id"
                v-model="entrega.entregador_id" style="height: 48px;" v-select required>
            <option value="">Selecione</option>
            <option v-for="vendedor in vendedores" :key="vendedor.id" :value="vendedor.id">
                @{{ vendedor.nome }}
            </option>
        </select>
    </div>
</div>
<div class="row g-3 justify-content-center mb-3">
    <div class="col-lg-5 col-md-6 text-center">
        <label for="entrega_bairro" class="form-label small fw-bold text-muted">Bairro</label>
        <select id="entrega_bairro" name="bairro" class="form-select select-input border-2"
                v-model="entrega.bairro_id" style="height: 48px; border-radius: 8px" v-select required>
            <option value="">Selecione</option>
            <option v-for="bairro in bairros" :key="bairro.id" :value="bairro.id">
                @{{ bairro.descricao }}
            </option>
        </select>
    </div>
    <div class="col-lg-5 col-md-6 text-center">
        <label for="entrega_rua" class="form-label small fw-bold text-muted">Rua</label>
        <input type="text" id="entrega_rua" name="rua" class="form-control border-2"
               v-model="entrega.rua" style="height: 48px; border-radius: 8px;" placeholder="Rua" autocomplete="on" required>
    </div>
    <div class="col-lg-2 col-md-12 text-center">
        <label for="entrega_numero" class="form-label small fw-bold text-muted">N°</label>
        <input type="text" id="entrega_numero" name="numero" class="form-control border-2 text-center"
               v-model="entrega.numero" style="height: 48px; border-radius: 8px;" placeholder="Número" autocomplete="on" required>
    </div>
</div>
<div class="row g-3 justify-content-center">
    <div class="col-md-4 text-center">
        <label for="data" class="form-label small fw-bold text-muted">Data</label>
        <input type="date" id="data" name="data" class="form-control border-2"
               v-model="entrega.data" style="height: 48px; border-radius: 8px;">
    </div>
    <div class="col-md-4 text-center">
        <label for="periodo" class="form-label small fw-bold text-muted">Período</label>
        <select class="form-select select-input border-2" name="periodo" id="periodo"
                v-model="entrega.periodo" style="height: 48px; border-radius: 8px" v-select>
            <option value="">Selecione</option>
            <option value="Manhã">Manhã</option>
            <option value="Tarde">Tarde</option>
            <option value="Noite">Noite</option>
        </select>
    </div>
    <div class="col-md-4 text-center">
        <label for="horas_entrega" class="form-label small fw-bold text-muted">Horas</label>
        <input type="time" id="horas_entrega" name="horas" class="form-control border-2 text-center"
               v-model="entrega.horas" style="height: 48px; border-radius: 8px;">
    </div>
</div>
