<?php
return ['modelo'=>'embeddinggemma:300m','dimensiones'=>768,'queue'=>'busqueda','timeout'=>45,'max_fragmentos'=>100,'max_candidatos'=>200,'max_vectores'=>2000,
    // Corte de relevancia calibrado con embeddinggemma:300m; revisar si cambia el modelo.
    'relevancia'=>['similitud'=>0.32,'relativa'=>0.85,'cobertura_alta'=>0.9,'similitud_minima'=>0.10,'cobertura_media'=>0.5,'similitud_media'=>0.25]];
